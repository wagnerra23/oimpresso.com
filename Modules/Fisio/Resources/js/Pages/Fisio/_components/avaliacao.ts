// Monta o corpo da avaliação a partir do formulário em seções (protótipo Avaliacao.dc.html).
//
// O prontuário guarda a avaliação nos 6 campos mínimos da Res. COFFITO 414/2012, validados
// pelo RegistrosController (UC-FPS-03). O formulário em seções só ORGANIZA o que o profissional
// escreve: cada seção vira texto dentro de um desses campos — assim o prontuário na tela, o PDF e
// o laudo continuam lendo os mesmos campos. Exceções (US-FISIO-081, Res. 414/2012): o prognóstico
// cinesiológico-funcional tem chave própria (`prognostico_cinesiologico`) e os qualificadores CIF
// do Brief ICF Core Set de dor generalizada vão em `cif` ({ codigo, qualificador }), validados no
// servidor; são eles que a seção do fisio no laudo conjunto do ServicoSocial lê.
//
// Regra que protege a Res. 414: se o texto principal de um campo estiver vazio, o campo vai
// vazio, mesmo com os complementos preenchidos. O servidor então recusa (422), como recusaria
// no formulário simples.

export const SINAIS_ALERTA = [
  'Febre ou perda de peso sem explicação',
  'Histórico de câncer',
  'Trauma importante recente',
  'Dor noturna que não alivia',
  'Dormência na região genital',
  'Alteração para urinar ou evacuar',
  'Fraqueza progressiva nas pernas',
] as const;

export interface LinhaExame { teste: string; resultado: string; obs: string }

/** Categoria do Brief ICF Core Set de dor generalizada (CifDorGeneralizada::catalogo). */
export interface CategoriaCif { codigo: string; categoria: string; componente: string; qualificadores: string[] }
// 	ype (não interface) para caber no FormDataConvertible do Inertia.
export type QualificadorCif = { codigo: string; qualificador: string };

export const ROTULO_QUALIFICADOR: Record<string, string> = {
  '0': 'nenhuma', '1': 'leve', '2': 'moderada', '3': 'grave', '4': 'completa', '8': 'não especificada', '9': 'não aplicável',
  '+1': 'facilitador leve', '+2': 'facilitador moderado', '+3': 'facilitador substancial', '+4': 'facilitador completo',
};

/** "b280: 3 (grave); d450: 2 (moderada)" — como a ficha mostra o `cif` assinado. */
export function cifLegivel(cif: unknown[]): string {
  const linhas = cif
    .filter((l): l is QualificadorCif => typeof l === 'object' && l !== null && 'codigo' in l && 'qualificador' in l)
    .map((l) => `${l.codigo}: ${l.qualificador}${ROTULO_QUALIFICADOR[l.qualificador] ? ` (${ROTULO_QUALIFICADOR[l.qualificador]})` : ''}`);
  return linhas.length ? linhas.join('; ') : '—';
}

export interface FormAvaliacao {
  queixa: string;
  historia: string;
  dorAgora: string;
  piorDor: string;
  pioraMelhora: string;
  tratamentos: string;
  medicamentos: string;
  atividade: string;
  trabalho: string;
  sono: string;
  antecedentes: string;
  exame: LinhaExame[];
  sinais: boolean[];
  diagnostico: string;
  prognostico: string;
  objetivo: string;
  sessoes: string;
  frequencia: string;
  plano: string;
  /** código CIF → qualificador marcado ('' = não avaliado). */
  cif: Record<string, string>;
}

export interface FichaDoPaciente { queixa?: string | null; objetivos?: string[] }

/** A queixa e os objetivos que já estão na ficha do paciente entram escritos (UC-FPS-56). */
export const formVazio = (ficha: FichaDoPaciente = {}): FormAvaliacao => ({
  queixa: ficha.queixa ?? '', historia: '', dorAgora: '', piorDor: '', pioraMelhora: '', tratamentos: '', medicamentos: '',
  atividade: '', trabalho: '', sono: '', antecedentes: '', exame: [{ teste: '', resultado: '', obs: '' }],
  sinais: SINAIS_ALERTA.map(() => false), diagnostico: '', prognostico: '', objetivo: (ficha.objetivos ?? []).join('\n'), sessoes: '', frequencia: '', plano: '', cif: {},
});

const t = (v: string) => v.trim();

/** Texto principal seguido dos complementos preenchidos, um por linha. Principal vazio = campo vazio. */
function comComplementos(principal: string, complementos: [string, string][]): string {
  if (!t(principal)) return '';
  const extras = complementos.filter(([, v]) => t(v)).map(([rotulo, v]) => `${rotulo}: ${t(v)}`);
  return [t(principal), ...extras].join('\n');
}

export function sinaisMarcados(f: FormAvaliacao): string[] {
  return SINAIS_ALERTA.filter((_, i) => f.sinais[i]);
}

export function montarCorpoAvaliacao(f: FormAvaliacao): Record<string, string | QualificadorCif[]> {
  const exame = f.exame
    .filter((l) => t(l.teste))
    .map((l) => `${t(l.teste)}: ${t(l.resultado) || '—'}${t(l.obs) ? ` (${t(l.obs)})` : ''}`);
  const marcados = sinaisMarcados(f);
  const triagem = marcados.length
    ? `Triagem de sinais de alerta: SIM para ${marcados.join('; ')}`
    : 'Triagem de sinais de alerta: nenhum sinal marcado';

  return {
    queixa_principal: t(f.queixa),
    historia_doenca: comComplementos(f.historia, [
      ['Dor agora (0–10)', f.dorAgora], ['Pior dor na semana (0–10)', f.piorDor], ['O que piora / o que melhora', f.pioraMelhora],
      ['Tratamentos anteriores', f.tratamentos], ['Medicamentos em uso', f.medicamentos], ['Atividade física', f.atividade],
      ['Trabalho', f.trabalho], ['Sono', f.sono], ['Antecedentes pessoais e familiares', f.antecedentes],
    ]),
    exame_fisico: exame.length ? [...exame, triagem].join('\n') : '',
    diagnostico_cinesiologico: t(f.diagnostico),
    prognostico_cinesiologico: t(f.prognostico),
    cif: Object.entries(f.cif).filter(([, q]) => q !== '').map(([codigo, qualificador]) => ({ codigo, qualificador })),
    objetivos: t(f.objetivo),
    plano_tratamento: comComplementos(f.plano, [
      ['Nº provável de sessões', f.sessoes], ['Frequência', f.frequencia],
    ]),
  };
}
