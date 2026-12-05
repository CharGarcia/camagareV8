import React, { useCallback, useLayoutEffect, useState } from 'react';
import { ActivityIndicator, FlatList, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { useFocusEffect, useNavigation, useRoute, RouteProp } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import type { RootStackParamList } from '../navigation/RootNavigator';
import { DocumentoCartera, obtenerDocumentosCartera, TotalesCartera } from '../api/cartera';
import { mensajeError } from '../api/client';
import { dinero } from './CarteraScreen';

function fecha(iso: string): string {
  if (!iso) return '';
  const [a, m, d] = iso.split('-');
  return `${d}-${m}-${a}`;
}

/** Documentos con saldo de un cliente (por cobrar) o de un proveedor (por pagar). Solo consulta. */
export default function CarteraDetalleScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<RootStackParamList>>();
  const { params } = useRoute<RouteProp<RootStackParamList, 'CarteraDetalle'>>();
  const { tipo, id, nombre, estado } = params;
  const esCobrar = tipo === 'cobrar';

  const [identificacion, setIdentificacion] = useState('');
  const [totales, setTotales] = useState<TotalesCartera | null>(null);
  const [documentos, setDocumentos] = useState<DocumentoCartera[]>([]);
  const [cargando, setCargando] = useState(true);
  const [refrescando, setRefrescando] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useLayoutEffect(() => {
    navigation.setOptions({ title: esCobrar ? 'Por cobrar' : 'Por pagar' });
  }, [navigation, esCobrar]);

  const cargar = useCallback(
    async (esRefresh = false) => {
      esRefresh ? setRefrescando(true) : setCargando(true);
      setError(null);
      try {
        const data = await obtenerDocumentosCartera(tipo, id, estado);
        setIdentificacion(data.tercero?.identificacion ?? '');
        setTotales(data.totales);
        setDocumentos(data.documentos);
      } catch (err) {
        setError(mensajeError(err, 'No se pudieron cargar los documentos.'));
      } finally {
        esRefresh ? setRefrescando(false) : setCargando(false);
      }
    },
    [tipo, id, estado]
  );

  useFocusEffect(
    useCallback(() => {
      cargar();
    }, [cargar])
  );

  const encabezado = (
    <View style={styles.cabecera}>
      <Text style={styles.nombre}>{nombre}</Text>
      {identificacion ? <Text style={styles.sub}>{identificacion}</Text> : null}
      {totales ? (
        <View style={styles.totales}>
          <View style={{ flex: 1 }}>
            <Text style={styles.totalEtiqueta}>Saldo</Text>
            <Text style={[styles.totalValor, { color: '#0d6efd' }]}>{dinero(totales.saldo)}</Text>
          </View>
          <View style={{ flex: 1 }}>
            <Text style={styles.totalEtiqueta}>Vencido</Text>
            <Text style={[styles.totalValor, { color: '#dc3545' }]}>{dinero(totales.vencido)}</Text>
          </View>
          <View style={{ flex: 1 }}>
            <Text style={styles.totalEtiqueta}>Documentos</Text>
            <Text style={styles.totalValor}>{totales.documentos}</Text>
          </View>
        </View>
      ) : null}
    </View>
  );

  if (cargando) {
    return <ActivityIndicator size="large" color="#0d6efd" style={{ marginTop: 40 }} />;
  }

  return (
    <View style={styles.container}>
      {error ? <Text style={styles.error}>{error}</Text> : null}
      <FlatList
        data={documentos}
        keyExtractor={(item) => `${item.tipo}-${item.id}`}
        contentContainerStyle={{ padding: 16, paddingBottom: 40 }}
        refreshControl={<RefreshControl refreshing={refrescando} onRefresh={() => cargar(true)} />}
        ListHeaderComponent={encabezado}
        ListEmptyComponent={<Text style={styles.vacio}>No hay documentos con este filtro.</Text>}
        renderItem={({ item }) => {
          const vencido = item.dias_vencido > 0;
          return (
            <View style={[styles.card, vencido && styles.cardVencida]}>
              <View style={styles.fila}>
                <Text style={styles.docNumero} numberOfLines={1}>
                  {item.tipo_nombre} {item.numero}
                </Text>
                <Text style={[styles.docSaldo, vencido && { color: '#dc3545' }]}>{dinero(item.saldo)}</Text>
              </View>
              <Text style={styles.sub}>
                Emisión {fecha(item.fecha_emision)}
                {item.fecha_vencimiento ? ` · Vence ${fecha(item.fecha_vencimiento)}` : ''}
              </Text>
              <Text style={[styles.sub, vencido ? { color: '#dc3545', fontWeight: '600' } : { color: '#198754' }]}>
                {vencido ? `Vencido hace ${item.dias_vencido} día${item.dias_vencido === 1 ? '' : 's'}` : 'Al día'}
              </Text>
              <View style={styles.detalle}>
                <Dato etiqueta="Total" valor={item.total} />
                <Dato etiqueta={esCobrar ? 'Cobrado' : 'Pagado'} valor={item.abonado} />
                {item.nc ? <Dato etiqueta="N. crédito" valor={item.nc} /> : null}
                {item.retenido ? <Dato etiqueta="Retenido" valor={item.retenido} /> : null}
              </View>
              {item.vendedor ? <Text style={styles.sub}>Vendedor: {item.vendedor}</Text> : null}
            </View>
          );
        }}
      />
    </View>
  );
}

function Dato({ etiqueta, valor }: { etiqueta: string; valor: number }) {
  return (
    <View style={{ marginRight: 14 }}>
      <Text style={styles.datoEtiqueta}>{etiqueta}</Text>
      <Text style={styles.datoValor}>{dinero(valor)}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#f5f6f8' },
  error: { color: '#dc3545', textAlign: 'center', marginTop: 12 },
  vacio: { color: '#888', textAlign: 'center', marginTop: 30 },
  cabecera: { backgroundColor: '#fff', borderRadius: 10, padding: 14, marginBottom: 12, elevation: 1 },
  nombre: { fontSize: 16, fontWeight: '700' },
  sub: { fontSize: 12, color: '#777', marginTop: 2 },
  totales: { flexDirection: 'row', marginTop: 12 },
  totalEtiqueta: { fontSize: 11, color: '#666', fontWeight: '700', textTransform: 'uppercase' },
  totalValor: { fontSize: 15, fontWeight: '700', marginTop: 2, color: '#333' },
  card: {
    backgroundColor: '#fff',
    borderRadius: 10,
    padding: 12,
    marginBottom: 10,
    elevation: 1,
    borderLeftWidth: 4,
    borderLeftColor: '#198754',
  },
  cardVencida: { borderLeftColor: '#dc3545' },
  fila: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  docNumero: { fontSize: 14, fontWeight: '600', flex: 1 },
  docSaldo: { fontSize: 15, fontWeight: '700', color: '#0d6efd' },
  detalle: { flexDirection: 'row', flexWrap: 'wrap', marginTop: 8 },
  datoEtiqueta: { fontSize: 11, color: '#888' },
  datoValor: { fontSize: 13, color: '#333' },
});
