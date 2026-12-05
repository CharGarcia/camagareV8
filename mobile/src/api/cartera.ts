import { api } from './client';

/** 'cobrar' = Cuentas por Cobrar (clientes); 'pagar' = Cuentas por Pagar (proveedores). */
export type TipoCartera = 'cobrar' | 'pagar';

export type EstadoCartera = 'PENDIENTES' | 'VENCIDAS' | 'AL_DIA';

export type TotalesCartera = {
  documentos: number;
  vencidos: number;
  saldo: number;
  vencido: number;
  al_dia: number;
};

export type TerceroCartera = {
  id: number;
  nombre: string;
  identificacion: string;
  documentos: number;
  vencidos: number;
  saldo: number;
  vencido: number;
  max_dias_vencido: number;
};

export type DocumentoCartera = {
  id: number;
  /** Cobrar: FACTURA | RECIBO | SALDO_INICIAL. Pagar: COMPRA | LIQUIDACION | IMPORTACION | SALDO_INICIAL. */
  tipo: string;
  tipo_nombre: string;
  numero: string;
  fecha_emision: string;
  fecha_vencimiento: string;
  total: number;
  /** Cobrado (por cobrar) o pagado (por pagar). */
  abonado: number;
  nc: number;
  retenido: number;
  saldo: number;
  dias_vencido: number;
  vendedor?: string;
};

const RUTA: Record<TipoCartera, string> = {
  cobrar: '/cuentas-por-cobrar',
  pagar: '/cuentas-por-pagar',
};

const NOMBRE_TIPO: Record<string, string> = {
  FACTURA: 'Factura',
  RECIBO: 'Recibo',
  SALDO_INICIAL: 'Saldo inicial',
};

export async function obtenerResumenCartera(
  tipo: TipoCartera,
  params: { estado: EstadoCartera; buscar?: string }
): Promise<{ totales: TotalesCartera; terceros: TerceroCartera[] }> {
  const resp = await api.get(`${RUTA[tipo]}/resumen`, { params });
  const data = resp.data.data;
  return {
    totales: data.totales,
    terceros: (tipo === 'cobrar' ? data.clientes : data.proveedores) ?? [],
  };
}

export async function obtenerDocumentosCartera(
  tipo: TipoCartera,
  idTercero: number,
  estado: EstadoCartera
): Promise<{
  tercero: { nombre: string; identificacion: string; email: string; telefono: string };
  totales: TotalesCartera;
  documentos: DocumentoCartera[];
}> {
  const params = tipo === 'cobrar' ? { id_cliente: idTercero, estado } : { id_proveedor: idTercero, estado };
  const resp = await api.get(`${RUTA[tipo]}/documentos`, { params });
  const data = resp.data.data;
  const documentos: DocumentoCartera[] = (data.documentos ?? []).map((d: any) => ({
    id: d.id,
    tipo: tipo === 'cobrar' ? d.origen : d.tipo,
    tipo_nombre: tipo === 'cobrar' ? NOMBRE_TIPO[d.origen] ?? d.origen : d.tipo_nombre,
    numero: d.numero,
    fecha_emision: d.fecha_emision,
    fecha_vencimiento: d.fecha_vencimiento,
    total: Number(d.total),
    abonado: Number(tipo === 'cobrar' ? d.cobrado : d.pagado),
    nc: Number(d.nc),
    retenido: Number(d.retenido),
    saldo: Number(d.saldo),
    dias_vencido: Number(d.dias_vencido),
    vendedor: d.vendedor,
  }));
  return {
    tercero: tipo === 'cobrar' ? data.cliente : data.proveedor,
    totales: data.totales,
    documentos,
  };
}
