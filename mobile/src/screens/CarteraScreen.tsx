import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  FlatList,
  RefreshControl,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { useFocusEffect, useNavigation, useRoute, RouteProp } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import type { RootStackParamList } from '../navigation/RootNavigator';
import { EstadoCartera, obtenerResumenCartera, TerceroCartera, TotalesCartera } from '../api/cartera';
import { mensajeError } from '../api/client';

export function dinero(v: number): string {
  return '$' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

const ESTADOS: { valor: EstadoCartera; etiqueta: string }[] = [
  { valor: 'PENDIENTES', etiqueta: 'Pendientes' },
  { valor: 'VENCIDAS', etiqueta: 'Vencidas' },
  { valor: 'AL_DIA', etiqueta: 'Al día' },
];

/**
 * Cuentas por Cobrar / Cuentas por Pagar (mismo diseño; el tipo llega por la ruta).
 * Totales arriba y saldo por cliente o proveedor; al tocar uno se ven sus documentos.
 * Solo consulta: los cobros y pagos se registran desde las facturas y compras.
 */
export default function CarteraScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<RootStackParamList>>();
  const { params } = useRoute<RouteProp<RootStackParamList, 'CuentasPorCobrar'>>();
  const tipo = params?.tipo ?? 'cobrar';
  const esCobrar = tipo === 'cobrar';

  const [estado, setEstado] = useState<EstadoCartera>('PENDIENTES');
  const [buscar, setBuscar] = useState('');
  const buscarRef = useRef('');
  const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const [totales, setTotales] = useState<TotalesCartera | null>(null);
  const [terceros, setTerceros] = useState<TerceroCartera[]>([]);
  const [cargando, setCargando] = useState(true);
  const [refrescando, setRefrescando] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // Descarta respuestas viejas si el usuario cambia de filtro antes de que llegue la anterior.
  const pedidoRef = useRef(0);

  const cargar = useCallback(
    async (esRefresh = false) => {
      const n = ++pedidoRef.current;
      esRefresh ? setRefrescando(true) : setCargando(true);
      setError(null);
      try {
        const data = await obtenerResumenCartera(tipo, { estado, buscar: buscarRef.current });
        if (n !== pedidoRef.current) return;
        setTotales(data.totales);
        setTerceros(data.terceros);
      } catch (err) {
        if (n === pedidoRef.current) setError(mensajeError(err, 'No se pudo cargar el reporte.'));
      } finally {
        if (n === pedidoRef.current) {
          setCargando(false);
          setRefrescando(false);
        }
      }
    },
    [tipo, estado]
  );

  useFocusEffect(
    useCallback(() => {
      cargar();
    }, [cargar])
  );

  useEffect(
    () => () => {
      if (debounceRef.current) clearTimeout(debounceRef.current);
    },
    []
  );

  function onBuscarChange(texto: string) {
    setBuscar(texto);
    buscarRef.current = texto;
    if (debounceRef.current) clearTimeout(debounceRef.current);
    debounceRef.current = setTimeout(() => cargar(), 400);
  }

  const encabezado = (
    <>
      {totales ? (
        <View style={styles.tarjetas}>
          <Tarjeta etiqueta={esCobrar ? 'Por cobrar' : 'Por pagar'} valor={dinero(totales.saldo)} color="#0d6efd" />
          <Tarjeta etiqueta="Vencido" valor={dinero(totales.vencido)} color="#dc3545" />
          <Tarjeta etiqueta="Al día" valor={dinero(totales.al_dia)} color="#198754" />
        </View>
      ) : null}
      {totales ? (
        <Text style={styles.resumenTexto}>
          {totales.documentos} documento{totales.documentos === 1 ? '' : 's'} · {terceros.length}{' '}
          {esCobrar ? (terceros.length === 1 ? 'cliente' : 'clientes') : terceros.length === 1 ? 'proveedor' : 'proveedores'}
          {totales.vencidos > 0 ? ` · ${totales.vencidos} vencido${totales.vencidos === 1 ? '' : 's'}` : ''}
        </Text>
      ) : null}
    </>
  );

  return (
    <View style={styles.container}>
      <View style={styles.toolbar}>
        <TextInput
          style={styles.buscador}
          placeholder={esCobrar ? 'Buscar cliente o identificación...' : 'Buscar proveedor o identificación...'}
          value={buscar}
          onChangeText={onBuscarChange}
        />
        <View style={styles.estados}>
          {ESTADOS.map((e) => (
            <TouchableOpacity
              key={e.valor}
              style={[styles.chip, estado === e.valor && styles.chipActivo]}
              onPress={() => setEstado(e.valor)}
            >
              <Text style={[styles.chipTexto, estado === e.valor && styles.chipTextoActivo]}>{e.etiqueta}</Text>
            </TouchableOpacity>
          ))}
        </View>
      </View>

      {error ? <Text style={styles.error}>{error}</Text> : null}

      {cargando ? (
        <ActivityIndicator size="large" color="#0d6efd" style={{ marginTop: 40 }} />
      ) : (
        <FlatList
          data={terceros}
          keyExtractor={(item, i) => `${item.id}-${i}`}
          contentContainerStyle={{ padding: 16, paddingBottom: 40 }}
          refreshControl={<RefreshControl refreshing={refrescando} onRefresh={() => cargar(true)} />}
          ListHeaderComponent={encabezado}
          ListEmptyComponent={
            <Text style={styles.vacio}>
              {esCobrar ? 'No hay cuentas por cobrar con este filtro.' : 'No hay cuentas por pagar con este filtro.'}
            </Text>
          }
          renderItem={({ item }) => (
            <TouchableOpacity
              style={styles.card}
              disabled={!item.id}
              onPress={() =>
                navigation.navigate('CarteraDetalle', { tipo, id: item.id, nombre: item.nombre, estado })
              }
            >
              <View style={{ flex: 1 }}>
                <Text style={styles.nombre} numberOfLines={1}>
                  {item.nombre}
                </Text>
                <Text style={styles.sub}>
                  {item.identificacion ? `${item.identificacion} · ` : ''}
                  {item.documentos} doc.
                  {item.vencidos > 0 ? ` · ${item.vencidos} vencido${item.vencidos === 1 ? '' : 's'}` : ''}
                </Text>
                {item.vencido > 0 ? (
                  <Text style={styles.vencidoTexto}>
                    Vencido {dinero(item.vencido)} · hasta {item.max_dias_vencido} días
                  </Text>
                ) : null}
              </View>
              <Text style={[styles.saldo, item.vencido > 0 && { color: '#dc3545' }]}>{dinero(item.saldo)}</Text>
            </TouchableOpacity>
          )}
        />
      )}
    </View>
  );
}

function Tarjeta({ etiqueta, valor, color }: { etiqueta: string; valor: string; color: string }) {
  return (
    <View style={styles.tarjeta}>
      <Text style={styles.tarjetaEtiqueta}>{etiqueta}</Text>
      <Text style={[styles.tarjetaValor, { color }]} numberOfLines={1} adjustsFontSizeToFit>
        {valor}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#f5f6f8' },
  toolbar: { padding: 16, paddingBottom: 10, backgroundColor: '#fff', borderBottomWidth: 1, borderBottomColor: '#eee' },
  buscador: {
    borderWidth: 1,
    borderColor: '#ccc',
    borderRadius: 8,
    paddingHorizontal: 12,
    paddingVertical: 8,
    backgroundColor: '#fff',
    fontSize: 14,
  },
  estados: { flexDirection: 'row', gap: 8, marginTop: 10 },
  chip: { borderWidth: 1, borderColor: '#0d6efd', borderRadius: 20, paddingHorizontal: 12, paddingVertical: 5 },
  chipActivo: { backgroundColor: '#0d6efd' },
  chipTexto: { fontSize: 13, color: '#0d6efd', fontWeight: '600' },
  chipTextoActivo: { color: '#fff' },
  error: { color: '#dc3545', textAlign: 'center', marginTop: 12 },
  vacio: { color: '#888', textAlign: 'center', marginTop: 30 },
  tarjetas: { flexDirection: 'row', gap: 8, marginBottom: 8 },
  tarjeta: { flex: 1, backgroundColor: '#fff', borderRadius: 10, padding: 10, elevation: 1 },
  tarjetaEtiqueta: { fontSize: 11, color: '#666', fontWeight: '700', textTransform: 'uppercase' },
  tarjetaValor: { fontSize: 15, fontWeight: '700', marginTop: 4 },
  resumenTexto: { fontSize: 12, color: '#777', marginBottom: 10 },
  card: {
    backgroundColor: '#fff',
    borderRadius: 10,
    padding: 14,
    marginBottom: 10,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    elevation: 1,
  },
  nombre: { fontSize: 15, fontWeight: '600' },
  sub: { fontSize: 12, color: '#777', marginTop: 2 },
  vencidoTexto: { fontSize: 12, color: '#dc3545', marginTop: 2 },
  saldo: { fontSize: 15, fontWeight: '700', color: '#0d6efd' },
});
