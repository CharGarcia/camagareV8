import { useCallback, useEffect, useRef } from 'react';
import { Alert } from 'react-native';
import * as Location from 'expo-location';
import * as SecureStore from 'expo-secure-store';
import { obtenerConfiguracionApp } from '../api/configuracion';
import { getIdEmpresa, getOrCreateDispositivoId } from '../auth/tokenStore';

/**
 * Recorrido de usuarios (docs/diseno/recorrido-usuarios-app-movil.md): ubicación
 * del celular al guardar una acción (pedido, factura, cobro, proforma, cliente…).
 *
 * - Solo si la empresa lo activó (GET /menu/configuracion). Si no, obtener()
 *   devuelve undefined, no se pide permiso y el cuerpo sale igual que antes.
 * - Solo «mientras se usa la app» (permiso de primer plano). Nunca en segundo plano.
 * - Empieza a muestrear al abrir el formulario y guarda la mejor lectura, para
 *   no hacer esperar al usuario al tocar Guardar (como máximo ESPERA_AL_GUARDAR).
 * - La primera vez por empresa muestra un aviso de que la ubicación se registra.
 *
 * Uso: const ubicacion = useUbicacionAccion();  …  { ..., ubicacion: await ubicacion.obtener() }
 */

export type UbicacionAccion = {
  latitud?: number;
  longitud?: number;
  precision_m?: number;
  simulada?: boolean;
  motivo?: 'sin_permiso' | 'gps_apagado' | 'sin_senal';
  capturado_en: string;
  dispositivo_id?: string;
};

const PRECISION_OBJETIVO = 20; // m: se deja de muestrear al lograrla
const MUESTREO_MAX_MS = 20000;
const ESPERA_AL_GUARDAR_MS = 5000;
const LECTURA_VIGENTE_MS = 2 * 60 * 1000;
const AVISO_KEY = 'cmg_aviso_ubicacion_';

type Lectura = { latitud: number; longitud: number; precision: number | null; simulada: boolean; at: number };
type Motivo = NonNullable<UbicacionAccion['motivo']>;

/** 'YYYY-MM-DD HH:MM:SS' en la hora local del celular (igual que Entregas). */
function fechaHoraLocalSQL(d = new Date()): string {
  const p = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}:${p(d.getSeconds())}`;
}

const esperar = (ms: number) => new Promise((r) => setTimeout(r, ms));

/** Aviso al empleado, una vez por empresa en este celular. */
async function avisoUnaVez(idEmpresa: number | null): Promise<void> {
  const key = AVISO_KEY + (idEmpresa ?? 0);
  if (await SecureStore.getItemAsync(key)) return;
  await new Promise<void>((resolve) =>
    Alert.alert(
      'Tu empresa registra la ubicación',
      'Cuando guardas pedidos, facturas, cobros, proformas, clientes, proveedores, órdenes de servicio o compras, ' +
        'la app registra dónde estabas en ese momento. Solo mientras usas la app: nunca en segundo plano.',
      [{ text: 'Entendido', onPress: () => resolve() }],
      { cancelable: false }
    )
  );
  await SecureStore.setItemAsync(key, new Date().toISOString());
}

/** @param habilitado false en pantallas que solo editan (p. ej. ficha de cliente existente). */
export function useUbicacionAccion(habilitado = true) {
  const ref = useRef({
    activa: false,
    motivo: null as Motivo | null,
    mejor: null as Lectura | null,
    sub: null as Location.LocationSubscription | null,
    timer: null as ReturnType<typeof setTimeout> | null,
    montado: true,
    inicio: null as Promise<void> | null,
  });

  const detener = useCallback(() => {
    const s = ref.current;
    if (s.timer) clearTimeout(s.timer);
    s.timer = null;
    s.sub?.remove();
    s.sub = null;
  }, []);

  /** Revisa permiso y GPS; deja el motivo si algo falta. */
  const verificar = useCallback(async (pedirPermiso: boolean): Promise<boolean> => {
    const s = ref.current;
    let permiso = await Location.getForegroundPermissionsAsync();
    if (!permiso.granted && pedirPermiso && permiso.canAskAgain) {
      permiso = await Location.requestForegroundPermissionsAsync();
    }
    if (!permiso.granted) {
      s.motivo = 'sin_permiso';
      return false;
    }
    if (!(await Location.hasServicesEnabledAsync())) {
      s.motivo = 'gps_apagado';
      return false;
    }
    s.motivo = null;
    return true;
  }, []);

  const muestrear = useCallback(async () => {
    const s = ref.current;
    if (s.sub || !s.montado) return;
    try {
      s.timer = setTimeout(detener, MUESTREO_MAX_MS);
      const sub = await Location.watchPositionAsync(
        { accuracy: Location.Accuracy.BestForNavigation, timeInterval: 1000, distanceInterval: 0 },
        (pos) => {
          const precision = pos.coords.accuracy ?? null;
          const ahora = Date.now();
          const actual = s.mejor;
          const vencida = !actual || ahora - actual.at > LECTURA_VIGENTE_MS;
          if (vencida || (precision != null && (actual!.precision == null || precision < actual!.precision))) {
            s.mejor = {
              latitud: pos.coords.latitude,
              longitud: pos.coords.longitude,
              precision,
              simulada: !!pos.mocked,
              at: ahora,
            };
          }
          if (precision != null && precision <= PRECISION_OBJETIVO) detener();
        }
      );
      // Si mientras se creaba la suscripción ya se detuvo (tiempo o pantalla cerrada), se descarta.
      if (s.montado && s.timer) s.sub = sub;
      else sub.remove();
    } catch {
      detener();
      if (!s.mejor) s.motivo = 'sin_senal';
    }
  }, [detener]);

  useEffect(() => {
    const s = ref.current;
    s.montado = true;
    s.inicio = (async () => {
      if (!habilitado) return;
      const cfg = await obtenerConfiguracionApp();
      if (!cfg.ubicacion.activa || !s.montado) return;
      s.activa = true;
      await avisoUnaVez(await getIdEmpresa());
      if (s.montado && (await verificar(true))) muestrear();
    })().catch(() => undefined);
    return () => {
      s.montado = false;
      detener();
    };
  }, [habilitado, detener, muestrear, verificar]);

  /** Ubicación para enviar en el cuerpo, o undefined si la empresa no la registra. */
  const obtener = useCallback(async (): Promise<UbicacionAccion | undefined> => {
    const s = ref.current;
    await s.inicio;
    if (!s.activa) return undefined;

    const base: UbicacionAccion = {
      capturado_en: fechaHoraLocalSQL(),
      dispositivo_id: await getOrCreateDispositivoId().catch(() => undefined),
    };

    const vigente = () => !!s.mejor && Date.now() - s.mejor.at <= LECTURA_VIGENTE_MS;
    if (!vigente()) {
      // Pudo dar permiso o prender el GPS después de abrir el formulario.
      if (s.motivo === null || (await verificar(false))) {
        muestrear();
        const hasta = Date.now() + ESPERA_AL_GUARDAR_MS;
        while (!vigente() && Date.now() < hasta && s.montado) await esperar(250);
      }
    }

    const l = s.mejor;
    if (!l || !vigente()) {
      return { ...base, motivo: s.motivo ?? 'sin_senal' };
    }
    return {
      ...base,
      latitud: l.latitud,
      longitud: l.longitud,
      precision_m: l.precision ?? undefined,
      simulada: l.simulada || undefined,
    };
  }, [muestrear, verificar]);

  return { obtener };
}
