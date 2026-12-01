import { api } from './client';
import { getIdEmpresa } from '../auth/tokenStore';

export type ConfigUbicacion = { activa: boolean; obligatoria: boolean };
export type ConfiguracionApp = { ubicacion: ConfigUbicacion };

const VIGENCIA_MS = 5 * 60 * 1000;
let cache: { idEmpresa: number | null; at: number; data: ConfiguracionApp } | null = null;

/**
 * Opciones de la empresa activa que cambian el comportamiento de la app
 * (GET /api/v1/menu/configuracion). Se guarda 5 minutos por empresa. Si el
 * servidor aún no tiene el endpoint o falla, todo queda apagado: la app se
 * comporta como antes.
 */
export async function obtenerConfiguracionApp(): Promise<ConfiguracionApp> {
  const idEmpresa = await getIdEmpresa();
  if (cache && cache.idEmpresa === idEmpresa && Date.now() - cache.at < VIGENCIA_MS) {
    return cache.data;
  }
  try {
    const resp = await api.get('/menu/configuracion');
    const u = resp.data?.data?.ubicacion ?? {};
    const data: ConfiguracionApp = {
      ubicacion: { activa: !!u.activa, obligatoria: !!u.obligatoria },
    };
    cache = { idEmpresa, at: Date.now(), data };
    return data;
  } catch {
    return { ubicacion: { activa: false, obligatoria: false } };
  }
}
