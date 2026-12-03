// Rótulos e formatadores da Captação, compartilhados pelas telas de projeto (ADR 0470).
// Valores chegam do servidor como número e datas como AAAA-MM-DD: formatar só aqui, em runtime.

export interface ProximoPrazo {
  data: string;
  rotulo: string;
  dias: number;
  urgente: boolean;
}

export const ROTULO_SITUACAO: Record<string, string> = {
  ideia: 'Ideia',
  elaboracao: 'Em elaboração',
  inscrito: 'Inscrito',
  aprovado: 'Aprovado',
  reprovado: 'Reprovado',
  captando: 'Captando',
  execucao: 'Em execução',
  prestacao_contas: 'Prestação de contas',
  encerrado: 'Encerrado',
};

export const ROTULO_TIPO: Record<string, string> = {
  edital_municipal: 'Edital municipal',
  edital_estadual: 'Edital estadual',
  lei_incentivo: 'Lei de incentivo',
  emenda_parlamentar: 'Emenda parlamentar',
  convenio_sus: 'Convênio SUS',
  captacao_privada: 'Captação privada',
  voluntariado: 'Voluntariado',
  formalizacao_juridica: 'Formalização jurídica',
  chamamento_mrosc: 'Chamamento público (MROSC)',
  outro: 'Outro',
};

export const ROTULO_INSTRUMENTO: Record<string, string> = {
  termo_fomento: 'Termo de fomento',
  termo_colaboracao: 'Termo de colaboração',
  acordo_cooperacao: 'Acordo de cooperação',
};

const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
export const moedaBr = (v: number | null | undefined) => (v === null || v === undefined ? '—' : moeda.format(v));
export const dataBr = (d: string | null | undefined) => (d ? d.slice(0, 10).split('-').reverse().join('/') : '—');

/** "vence em 3 dias", "vence hoje", "venceu há 2 dias". */
export function textoPrazo(p: ProximoPrazo): string {
  if (p.dias < 0) return `venceu há ${-p.dias} ${-p.dias === 1 ? 'dia' : 'dias'}`;
  if (p.dias === 0) return 'vence hoje';
  return `vence em ${p.dias} ${p.dias === 1 ? 'dia' : 'dias'}`;
}