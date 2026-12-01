import { api } from './client';
import type { UbicacionAccion } from '../hooks/useUbicacionAccion';

export type CompraListado = {
  id: number;
  establecimiento_prov: string;
  punto_emision_prov: string;
  secuencial_prov: string;
  numero_autorizacion: string;
  tipo_comprobante: string;
  tipo_comprobante_nombre: string | null;
  fecha_emision: string;
  proveedor_nombre: string;
  proveedor_ruc: string;
  sustento_nombre: string | null;
  total_sin_impuestos: string;
  monto_iva: string;
  importe_total: string;
  total_pagado: string;
  total_nc: string;
  total_retencion: string;
  estado: string;
};

export async function listarCompras(params: { buscar?: string; page?: number } = {}) {
  const resp = await api.get('/compras/listar', { params });
  return resp.data as { data: CompraListado[]; meta: { total: number; total_pages: number; page: number } };
}

export type CompraDetalleLinea = {
  id: number;
  descripcion: string;
  producto_nombre: string | null;
  cantidad: string;
  precio_unitario: string;
  descuento: string;
  precio_total_sin_impuesto: string;
};

export type CompraDetalle = CompraListado & {
  proveedor_direccion: string | null;
  proveedor_email: string | null;
  detalles: CompraDetalleLinea[];
  pagos: Array<{ forma_pago: string; total: string; plazo?: string; unidad_tiempo?: string }>;
};

export async function obtenerCompra(id: number) {
  const resp = await api.get('/compras/obtener', { params: { id } });
  return resp.data.data as CompraDetalle;
}

export type CargaAutorizacionResultado = {
  id: number | null;
  existe: boolean;
  estado_registro: string;
  mensaje: string;
  numero_documento: string | null;
  tipo_nombre: string | null;
  emisor: string | null;
  total: number | null;
};

export async function cargarCompraPorAutorizacion(numeroAutorizacion: string, ubicacion?: UbicacionAccion) {
  const resp = await api.post('/compras/cargar-por-autorizacion', { numero_autorizacion: numeroAutorizacion, ubicacion });
  return resp.data.data as CargaAutorizacionResultado;
}

export type FormaPago = { id: number; nombre: string; comportamiento?: string | null };
export type PuntoEmision = { id_punto: number; punto: string; id_estab: number; estab: string };

export async function obtenerDependenciasPago() {
  const resp = await api.get('/compras/dependencias-pago');
  return resp.data.data as { formas_pago: FormaPago[]; puntos: PuntoEmision[] };
}

export type RegistrarPagoInput = {
  /** Recorrido de usuarios: ubicación al guardar (solo si la empresa lo activó). */
  ubicacion?: UbicacionAccion;
  id_compra: number;
  monto_pagar: number;
  id_punto_emision: number;
  id_forma_pago: number;
  fecha_emision?: string;
  tipo_operacion_bancaria?: string;
  numero_operacion?: string;
  observaciones?: string;
};

export async function registrarPagoCompra(input: RegistrarPagoInput) {
  const resp = await api.post('/compras/registrar-pago', input);
  return resp.data.data as { id_egreso: number; numero_egreso: string; saldo_restante: number };
}
