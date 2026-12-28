import type { TomPilula } from '../../_components/CrmBlocos';

export const SITUACAO_DA_IMPLANTACAO: Record<string, [string, TomPilula]> = { andamento: ['Em andamento', 'info'], pausada: ['Pausada', 'warn'], concluida: ['Concluída', 'ok'], cancelada: ['Cancelada', 'mute'] };
