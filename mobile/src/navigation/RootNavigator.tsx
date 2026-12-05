import React from 'react';
import { ActivityIndicator, TouchableOpacity, View } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { NavigationContainer } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { useAuth } from '../auth/AuthContext';
import LoginScreen from '../screens/LoginScreen';
import SeleccionEmpresaScreen from '../screens/SeleccionEmpresaScreen';
import MenuScreen from '../screens/MenuScreen';
import SeleccionSerieScreen from '../screens/SeleccionSerieScreen';
import PedidosListScreen from '../screens/PedidosListScreen';
import PedidoFormScreen from '../screens/PedidoFormScreen';
import EntregasListScreen from '../screens/EntregasListScreen';
import EntregaScreen from '../screens/EntregaScreen';
import ClientesListScreen from '../screens/ClientesListScreen';
import ClienteFormScreen from '../screens/ClienteFormScreen';
import ProductosListScreen from '../screens/ProductosListScreen';
import ProductoFormScreen from '../screens/ProductoFormScreen';
import FacturasVentaListScreen from '../screens/FacturasVentaListScreen';
import FacturaVentaFormScreen from '../screens/FacturaVentaFormScreen';
import AsistenciaScreen from '../screens/AsistenciaScreen';
import ComprasListScreen from '../screens/ComprasListScreen';
import CompraDetailScreen from '../screens/CompraDetailScreen';
import CompraCargarScreen from '../screens/CompraCargarScreen';
import CompraPagoScreen from '../screens/CompraPagoScreen';
import DashboardScreen from '../screens/DashboardScreen';
import ProveedoresListScreen from '../screens/ProveedoresListScreen';
import ProveedorFormScreen from '../screens/ProveedorFormScreen';
import ReporteVentasScreen from '../screens/ReporteVentasScreen';
import ReporteComprasScreen from '../screens/ReporteComprasScreen';
import ServicioExternoListScreen from '../screens/ServicioExternoListScreen';
import ServicioExternoFormScreen from '../screens/ServicioExternoFormScreen';
import ServicioExternoDetailScreen from '../screens/ServicioExternoDetailScreen';
import ProformasListScreen from '../screens/ProformasListScreen';
import ProformaFormScreen from '../screens/ProformaFormScreen';
import CarteraScreen from '../screens/CarteraScreen';
import CarteraDetalleScreen from '../screens/CarteraDetalleScreen';
import type { EstadoCartera, TipoCartera } from '../api/cartera';

export type RootStackParamList = {
  Login: undefined;
  SeleccionEmpresa: undefined;
  Asistencia: undefined;
  Menu: undefined;
  SeleccionSerie: { irANuevoPedido?: boolean } | undefined;
  PedidosList: undefined;
  PedidoForm: { id?: number } | undefined;
  EntregasList: undefined;
  Entrega: { id: number };
  ClientesList: undefined;
  ClienteForm: { id?: number } | undefined;
  ProductosList: undefined;
  ProductoForm: { id?: number } | undefined;
  FacturasVentaList: undefined;
  FacturaVentaForm: { id?: number } | undefined;
  ComprasList: undefined;
  CompraDetail: { id: number };
  CompraCargar: undefined;
  CompraPago: { id: number };
  Dashboard: undefined;
  ProveedoresList: undefined;
  ProveedorForm: { id?: number } | undefined;
  ReporteVentas: undefined;
  ReporteCompras: undefined;
  ServicioExternoList: undefined;
  ServicioExternoForm: undefined;
  ServicioExternoDetail: { id: number };
  ProformasList: undefined;
  ProformaForm: { id?: number } | undefined;
  CuentasPorCobrar: { tipo: TipoCartera } | undefined;
  CuentasPorPagar: { tipo: TipoCartera } | undefined;
  CarteraDetalle: { tipo: TipoCartera; id: number; nombre: string; estado: EstadoCartera };
};

const Stack = createNativeStackNavigator<RootStackParamList>();

export default function RootNavigator() {
  const { cargando: cargandoAuth, autenticado, requiereSeleccionEmpresa, idEmpresa } = useAuth();

  if (cargandoAuth) {
    return (
      <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
        <ActivityIndicator size="large" color="#0d6efd" />
      </View>
    );
  }

  return (
    <NavigationContainer>
      <Stack.Navigator
        screenOptions={({ navigation }) => {
          const enEmpresa = autenticado && !requiereSeleccionEmpresa;
          return {
            headerStyle: { backgroundColor: '#0d6efd' },
            headerTintColor: '#fff',
            // Flecha de regresar dibujada por la app en vez de la nativa: la nativa a veces no
            // respondía al entrar a un módulo justo después de elegir la empresa. Si por algún
            // motivo no hay pantalla anterior, lleva al menú en lugar de no hacer nada.
            headerBackVisible: false,
            headerLeft: () =>
              navigation.canGoBack() || enEmpresa ? (
                <TouchableOpacity
                  onPress={() => {
                    if (navigation.canGoBack()) {
                      navigation.goBack();
                    } else {
                      navigation.reset({ index: 0, routes: [{ name: 'Menu' }] });
                    }
                  }}
                  hitSlop={{ top: 12, bottom: 12, left: 12, right: 12 }}
                  style={{ paddingRight: 16 }}
                  accessibilityLabel="Regresar"
                >
                  <Ionicons name="arrow-back" size={24} color="#fff" />
                </TouchableOpacity>
              ) : null,
            // Casa en todas las pantallas de la empresa: vuelve directo al menú, sin importar
            // cuántas pantallas haya abiertas (reset deja el menú como única pantalla).
            headerRight: () =>
              enEmpresa ? (
                <TouchableOpacity
                  onPress={() => navigation.reset({ index: 0, routes: [{ name: 'Menu' }] })}
                  hitSlop={{ top: 12, bottom: 12, left: 12, right: 12 }}
                  accessibilityLabel="Volver al menú"
                >
                  <Ionicons name="home-outline" size={22} color="#fff" />
                </TouchableOpacity>
              ) : null,
          };
        }}
      >
        {!autenticado ? (
          <Stack.Screen name="Login" component={LoginScreen} options={{ headerShown: false }} />
        ) : requiereSeleccionEmpresa ? (
          <Stack.Screen name="SeleccionEmpresa" component={SeleccionEmpresaScreen} options={{ headerShown: false }} />
        ) : (
          <Stack.Group navigationKey={`empresa-${idEmpresa ?? 0}`}>
            <Stack.Screen name="Menu" component={MenuScreen} options={{ headerShown: false, title: 'Menú' }} />
            {/* Con cabecera: antes no tenía y no había cómo regresar con un botón. */}
            <Stack.Screen name="SeleccionSerie" component={SeleccionSerieScreen} options={{ title: 'Serie' }} />
            <Stack.Screen name="PedidosList" component={PedidosListScreen} options={{ title: 'Pedidos' }} />
            <Stack.Screen name="PedidoForm" component={PedidoFormScreen} options={{ title: 'Pedido' }} />
            <Stack.Screen name="EntregasList" component={EntregasListScreen} options={{ title: 'Entregas pendientes' }} />
            <Stack.Screen name="Entrega" component={EntregaScreen} options={{ title: 'Registrar entrega' }} />
            <Stack.Screen name="ClientesList" component={ClientesListScreen} options={{ title: 'Clientes' }} />
            <Stack.Screen name="ClienteForm" component={ClienteFormScreen} options={{ title: 'Cliente' }} />
            <Stack.Screen name="ProductosList" component={ProductosListScreen} options={{ title: 'Productos' }} />
            <Stack.Screen name="ProductoForm" component={ProductoFormScreen} options={{ title: 'Producto' }} />
            <Stack.Screen name="FacturasVentaList" component={FacturasVentaListScreen} options={{ title: 'Facturas de venta' }} />
            <Stack.Screen name="FacturaVentaForm" component={FacturaVentaFormScreen} options={{ title: 'Factura' }} />
            <Stack.Screen name="ComprasList" component={ComprasListScreen} options={{ title: 'Compras' }} />
            <Stack.Screen name="CompraDetail" component={CompraDetailScreen} options={{ title: 'Compra' }} />
            <Stack.Screen name="CompraCargar" component={CompraCargarScreen} options={{ title: 'Nueva compra' }} />
            <Stack.Screen name="CompraPago" component={CompraPagoScreen} options={{ title: 'Registrar pago' }} />
            <Stack.Screen name="Dashboard" component={DashboardScreen} options={{ title: 'Dashboard' }} />
            <Stack.Screen name="ProveedoresList" component={ProveedoresListScreen} options={{ title: 'Proveedores' }} />
            <Stack.Screen name="ProveedorForm" component={ProveedorFormScreen} options={{ title: 'Proveedor' }} />
            <Stack.Screen name="ReporteVentas" component={ReporteVentasScreen} options={{ title: 'Reporte de ventas' }} />
            <Stack.Screen name="ReporteCompras" component={ReporteComprasScreen} options={{ title: 'Reporte de compras' }} />
            <Stack.Screen name="ServicioExternoList" component={ServicioExternoListScreen} options={{ title: 'Servicio externo' }} />
            <Stack.Screen name="ServicioExternoForm" component={ServicioExternoFormScreen} options={{ title: 'Nueva orden' }} />
            <Stack.Screen name="ServicioExternoDetail" component={ServicioExternoDetailScreen} options={{ title: 'Orden de servicio' }} />
            <Stack.Screen name="ProformasList" component={ProformasListScreen} options={{ title: 'Proformas' }} />
            <Stack.Screen name="ProformaForm" component={ProformaFormScreen} options={{ title: 'Proforma' }} />
            <Stack.Screen
              name="CuentasPorCobrar"
              component={CarteraScreen}
              initialParams={{ tipo: 'cobrar' }}
              options={{ title: 'Cuentas por cobrar' }}
            />
            <Stack.Screen
              name="CuentasPorPagar"
              component={CarteraScreen}
              initialParams={{ tipo: 'pagar' }}
              options={{ title: 'Cuentas por pagar' }}
            />
            <Stack.Screen name="CarteraDetalle" component={CarteraDetalleScreen} options={{ title: 'Documentos' }} />
          </Stack.Group>
        )}
        {/* Fuera del bloqueo de login a propósito: quien marca asistencia (ej. guardias)
            no necesariamente tiene usuario del sistema. */}
        <Stack.Screen name="Asistencia" component={AsistenciaScreen} options={{ title: 'Marcar asistencia' }} />
      </Stack.Navigator>
    </NavigationContainer>
  );
}
