// Formatos e envios comuns das telas de Gestão.
import { router } from '@inertiajs/react';

export const brl = (v: number | string | null | undefined) =>
  v === null || v === undefined ? '—' : Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
export const numeroBr = (v: number, casas = 0) => v.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });
export const porcento = (v: number | null | undefined) => (v === null || v === undefined ? '—' : `${numeroBr(v, 1)}%`);
/** 2026-11-05 → 05/11/2026 */
export const diaMesAno = (iso: string | null | undefined) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '—');
export const horas = (min: number) => `${min < 0 ? '-' : ''}${String(Math.floor(Math.abs(min) / 60)).padStart(2, '0')}:${String(Math.abs(min) % 60).padStart(2, '0')}`;
export const mesPorExtenso = (m: string) => new Date(`${m}-15T12:00:00`).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' });

export const enviar = (url: string, dados: Record<string, unknown> = {}) => router.post(url, dados as never, { preserveScroll: true });
export const apagar = (url: string) => router.delete(url, { preserveScroll: true });
