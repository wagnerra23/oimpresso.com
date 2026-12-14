// Harness de usabilidade: renderiza as PÁGINAS REAIS (sem cópia) com props de exemplo, como o
// servidor mandaria. Estado escolhido por ?h=<tela>.<estado>. Sem banco e sem servidor do app:
// as chamadas fetch (PIN, consentimento, check-in) são respondidas pelo Playwright (page.route).
import '@fontsource/ibm-plex-sans/400.css';
import '@fontsource/ibm-plex-sans/500.css';
import '@fontsource/ibm-plex-sans/600.css';
import '@fontsource/ibm-plex-sans/700.css';
import '@fontsource/ibm-plex-mono/400.css';
import '@fontsource/ibm-plex-mono/500.css';
import './harness.css';
import { createRoot } from 'react-dom/client';
import AppPaciente from '../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/App';
import Membro from '../../../Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro';
import PortalFisio from '../../../Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal';
import Exercicios from '../../../Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Exercicios';

const TOKEN = 'tok-exemplo';
const QR = 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="#fff"/><rect x="1" y="1" width="3" height="3"/><rect x="6" y="1" width="3" height="3"/><rect x="1" y="6" width="3" height="3"/><rect x="5" y="5" width="2" height="2"/></svg>');

const amanha = new Date(Date.now() + 86400000); amanha.setHours(14, 30, 0, 0);
const semana = new Date(Date.now() + 5 * 86400000); semana.setHours(9, 0, 0, 0);

// ── App do paciente (NucleoPaciente) ──────────────────────────────────────────────
// Barra de baixo do associado (fluxo único): a mesma no app, nas telas de saúde e na Carteira.
const BARRA = [
  { chave: 'hoje', rotulo: 'Hoje', href: '?h=np.associado' },
  { chave: 'exercicios', rotulo: 'Exercícios', href: '?h=saude.exercicios' },
  { chave: 'documentos', rotulo: 'Documentos', href: '#' },
  { chave: 'relatorio', rotulo: 'Relatório', href: '#' },
  { chave: 'carteira', rotulo: 'Carteira', href: '?h=assoc.dados' },
];

const np = {
  invalido: { erro: 'link_invalido', etapa: null, token: TOKEN },
  pin: { erro: null, etapa: 'pin', token: TOKEN, tentativas_restantes: 5, lembrar_dias: 30 },
  travado: { erro: null, etapa: 'pin', token: TOKEN, tentativas_restantes: 0, lembrar_dias: 30 },
  consentimento: { erro: null, etapa: 'consentimento', token: TOKEN, clinica: 'Clínica Viva Bem', consentimento: { purpose: 'teleatendimento', version: '2026.1' }, opcionais: [{ purpose: 'whatsapp', version: '2026.1' }, { purpose: 'camera', version: '2026.1' }] },
  inicio: {
    erro: null, etapa: 'inicio', token: TOKEN, clinica: 'Clínica Viva Bem', primeiro_nome: 'Maria',
    cartoes: [{ chave: 'fisio', titulo: 'Fisioterapia', descricao: 'Seus exercícios de hoje e o registro do dia', href: '?h=fisio.hoje', alerta: false },
      { chave: 'to', titulo: 'Terapia Ocupacional', descricao: 'Nova orientação da sua terapeuta', href: '#', alerta: true }],
    consultas: [
      { origem: 'fisio', inicio: amanha.toISOString(), titulo: 'Sessão de fisioterapia', profissional: 'Dra. Ana', situacao: 'marcada', href: '?h=fisio.hoje' },
      { origem: 'recepcao', inicio: semana.toISOString(), titulo: 'Consulta de reumatologia', profissional: 'Dr. Paulo', situacao: 'marcada', href: null },
    ],
    consentimentos: [
      { purpose: 'teleatendimento', version: '2026.1', ativo: true }, { purpose: 'whatsapp', version: '2026.1', ativo: true },
      { purpose: 'camera', version: '2026.1', ativo: false }, { purpose: 'imagem', version: '2026.1', ativo: false },
      { purpose: 'marketing', version: '2026.1', ativo: false }, { purpose: 'treino_ia', version: '2026.1', ativo: false },
    ],
  },
  get associado() {
    return { ...this.inicio, barra: BARRA, cartoes: [...this.inicio.cartoes, { chave: 'associacao', origem: 'AGFESC · associação', titulo: 'AGFESC', descricao: 'Carteirinha, mensalidade e assembleia da sua associação.', href: '?h=assoc.dados', alerta: true, conta: true,
      itens: [{ rotulo: 'Carteirinha', valor: 'Ativa', tom: 'pos', href: '?h=assoc.dados' }, { rotulo: 'Mensalidade', valor: '1 mês em aberto', tom: 'neg', href: '?h=assoc.dados' }, { rotulo: 'Meu laudo', valor: 'Etapa 3 de 6', tom: null, href: '?h=assoc.dados#secao-laudo' }, { rotulo: 'Meus direitos', valor: null, tom: null, href: '?h=assoc.dados#secao-direitos' }],
      pendencias: [{ texto: 'Sua mensalidade está em aberto.', href: '?h=assoc.dados#secao-mensalidade' }] }],
      pendencias: [{ texto: 'Sua mensalidade está em aberto.', href: '?h=assoc.dados#secao-mensalidade' }] };
  },
  vazio: { erro: null, etapa: 'inicio', token: TOKEN, clinica: 'Clínica Viva Bem', primeiro_nome: 'Maria', cartoes: [], consultas: [], consentimentos: [{ purpose: 'teleatendimento', version: '2026.1', ativo: true }] },
};

// ── Área da associada (Associacoes/Public/Membro) ────────────────────────────────
const carteirinha = { etapa: 3, recado: 'Traga o laudo do reumatologista na próxima reunião.', etapas: [
  { n: 1, titulo: 'Pedido aberto', dica: 'A associação abriu o seu pedido.', data: '2026-11-02' },
  { n: 2, titulo: 'Documentos conferidos', dica: 'RG, comprovante e laudo.', data: '2026-11-10' },
  { n: 3, titulo: 'Avaliação da equipe', dica: 'A equipe preenche o laudo biopsicossocial.', data: null },
  { n: 4, titulo: 'Laudo assinado', dica: 'Cada profissional assina a sua parte.', data: null },
  { n: 5, titulo: 'Envio à FCEE', dica: 'A associação manda o pedido da CIPF.', data: null },
  { n: 6, titulo: 'Carteirinha pronta', dica: 'Você recebe a carteirinha.', data: null },
] };
const area = {
  carteirinha_digital: { numero: '000123', nome: 'Maria Aparecida da Silva', associacao: 'AGFESC', situacao: 'ativa', desde: '2025-03-10', codigo: 'AGF-7Q2K-91XZ', conferir_url: '#', qr: QR },
  laudo_equipe: { situacao: 'em_secoes', rotulo: 'Em preenchimento pela equipe', concluido_em: null, profissoes: [{ rotulo: 'Fisioterapia', assinada: true }, { rotulo: 'Psicologia', assinada: false }, { rotulo: 'Serviço social', assinada: false }] },
  direitos: {
    guia: [
      { chave: 'cipf', titulo: 'Carteira de identificação (CIPF)', resumo: 'A CIPF garante atendimento prioritário em SC.', pontos: ['Fila preferencial', 'Meia-entrada em eventos culturais'], cuidado: 'Precisa de laudo atualizado.' },
      { chave: 'bpc', titulo: 'BPC/LOAS', resumo: 'Benefício de 1 salário mínimo para quem tem renda baixa.', pontos: ['Renda por pessoa até 1/4 do salário mínimo'], cuidado: null },
    ],
    leis: [{ nivel: 'estadual', numero: 'Lei 18.479/2022', titulo: 'Fibromialgia como deficiência em SC' }, { nivel: 'federal', numero: 'Lei 14.705/2023', titulo: 'Diretrizes de atendimento à fibromialgia no SUS' }],
  },
  documentos: [{ chave: 'rg', titulo: 'RG ou CNH', entregue: true }, { chave: 'laudo', titulo: 'Laudo do reumatologista', entregue: false }, { chave: 'comprov', titulo: 'Comprovante de residência', entregue: false }],
};
const dados = { nome: 'Maria Aparecida da Silva', associacao: 'AGFESC — Associação Girassóis', situacao: 'ativa', entrou_em: '2025-03-10' };
const consentimentosAssoc = [
  { finalidade: 'associada', vigente: true, concedido_em: '2025-03-10', revogavel: false },
  { finalidade: 'whatsapp', vigente: true, concedido_em: '2025-03-10', revogavel: true },
  { finalidade: 'dossie_saude', vigente: true, concedido_em: '2025-04-02', revogavel: true },
];
const assembleia = { id: 7, tipo: 'ordinaria', data: semana.toISOString(), local: 'Salão da Igreja Matriz, Criciúma', pauta: '1. Prestação de contas\n2. Eleição da diretoria', confirmada: false };
const assoc = {
  invalido: { erro: 'link_invalido', etapa: null, token: TOKEN },
  dados: { erro: null, etapa: 'dados', token: TOKEN, barra: BARRA, dados, consentimentos: consentimentosAssoc, carteirinha, area,
    mensalidade: { situacao: 'atrasada', meses: 1, proxima: { valor: 15, vencimento: '2026-12-10' }, pagar_url: '#pagar' }, assembleia },
  vazio: { erro: null, etapa: 'dados', token: TOKEN, dados, consentimentos: consentimentosAssoc, carteirinha: null,
    area: { ...area, laudo_equipe: null, direitos: { guia: [], leis: [] }, documentos: [] },
    mensalidade: { situacao: 'sem_mensalidade', meses: 0, proxima: null, pagar_url: null }, assembleia: null },
};

// ── Destino do check-in: portal do Fisio (o cartão "Fisioterapia" do app leva até ele) ─
const fisio = {
  hoje: {
    erro: null, etapa: 'hoje', token: TOKEN, clinica: 'Clínica Viva Bem', modo: 'normal', registrado_hoje: false, guardar_offline: true,
    jogo: { xp: 120, nivel: 2, xp_no_nivel: 20, xp_para_proximo: 80, sequencia: 3, em_pausa: false, dias_cumpridos: 6 },
    ritmo: { meta: 3, semana: ['feito', 'feito', 'hoje', 'futuro', 'futuro', 'futuro', 'futuro'], semanas: [2, 3, 1, 3, 2, 3, 2] },
    hoje: { itens: [
      { id: 1, nome: 'Alongamento de pescoço', passos: ['Sente com a coluna reta', 'Incline a cabeça devagar'], cuidados: ['Pare se doer forte'], sets: 1, reps: 5, hold_s: 15, times_per_day: 1, notes: null },
      { id: 2, nome: 'Respiração diafragmática', passos: ['Mão na barriga', 'Inspire pelo nariz'], cuidados: [], sets: 1, reps: 10, hold_s: null, times_per_day: 2, notes: null },
      { id: 3, nome: 'Caminhada leve', passos: ['10 minutos no plano'], cuidados: [], sets: null, reps: null, hold_s: null, times_per_day: 1, notes: null },
    ] },
    crise: { itens: ['Respiração diafragmática', 'Bolsa morna 15 min'] },
    red_flags: ['febre', 'queda', 'dor_noturna_intensa', 'perda_forca_pernas'],
    consentimentos: { teleatendimento: true, whatsapp: true }, relato: null, extensoes: [],
  },
};

const programa = {
  origem: 'Fisioterapia · Dra. Ana',
  itens: [
    { id: 1, nome: 'Alongamento do pescoço', passos: ['Sente-se reto', 'Incline a cabeça devagar para o lado'], cuidados: ['Sem forçar'], series: 2, repeticoes: 5, segurar_s: 20, vezes_ao_dia: 2, observacao: null },
    { id: 2, nome: 'Caminhada leve', passos: ['Caminhe em ritmo confortável'], cuidados: [], series: null, repeticoes: null, segurar_s: null, vezes_ao_dia: 1, observacao: '10 minutos' },
  ],
  leve: ['Só o alongamento do pescoço, 1 vez'], dia_ruim: false, instrucao_pare: 'Pare se a dor passar de 7.',
};
const saude = {
  exercicios: { token: TOKEN, programa, barra: BARRA },
  exercicios_sem_barra: { token: TOKEN, programa, barra: null },
};

const PAGINAS: Record<string, { C: (p: never) => JSX.Element; estados: Record<string, unknown> }> = {
  saude: { C: Exercicios as never, estados: saude },
  np: { C: AppPaciente as never, estados: np },
  assoc: { C: Membro as never, estados: assoc },
  fisio: { C: PortalFisio as never, estados: fisio },
};

const [tela, estado] = (new URLSearchParams(location.search).get('h') ?? 'np.pin').split('.');
const pagina = PAGINAS[tela];
const props = pagina?.estados[estado];
document.documentElement.dataset.harness = `${tela}.${estado}`;
const raiz = createRoot(document.getElementById('app')!);
if (!pagina || !props) raiz.render(<p>Estado desconhecido: {tela}.{estado}</p>);
else { const C = pagina.C as unknown as (p: unknown) => JSX.Element; raiz.render(<C {...(props as object)} />); }
