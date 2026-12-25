// Dados inventados para os testes e a prévia das telas da empresa de software (US-FORJA-030). Nenhum cliente real.
export const pode = { fazer: true, decidir: true, publicar: true, dono: true };
export const filtros = { mes: '2027-03', ciclo: null, dias: 90, equipe: null };
const empresas = [{ id: 98, nome: 'Equipe da casa' }, { id: 99, nome: 'Gráfica Exemplo' }, { id: 97, nome: 'Oficina Modelo' }];
const equipe = [{ usuario: 'ana', nome: 'Ana Prado' }, { usuario: 'beto', nome: 'Beto Lima' }];
const t = (id: string, titulo: string, situacao: string, extra = {}) => ({ id, titulo, situacao, quem: 'ana', horas: 4, meta: null, ...extra });

export const dados = {
  defeitos: {
    equipe, versoes: [{ id: 5, numero: '2027.03.12' }],
    erros: [
      { assinatura: 'a'.repeat(40), erro: 'EstoqueNegativo', local: 'VendaController.php:120', gravidade: 4, vezes: 38, empresas: 3, primeira: '2027-03-12 09:10:00', ultima: '2027-03-17 08:40:00', tarefa: null, prazo_em: null, estourou: false, versao: null, versao_id: null, voltou_em: null, resolvido_em: null, o_que_houve: null, o_que_evita: null },
      { assinatura: 'b'.repeat(40), erro: 'NotaSemDesconto', local: 'NotaService.php:77', gravidade: 3, vezes: 6, empresas: 1, primeira: '2027-03-14 10:00:00', ultima: '2027-03-16 15:20:00', tarefa: { id: 'DEV-41', titulo: 'Nota sai sem o desconto', situacao: 'doing', quem: 'ana' }, prazo_em: '2027-03-16 18:00:00', estourou: true, versao: '2027.03.12', versao_id: 5, voltou_em: '2027-03-16 15:20:00', resolvido_em: null, o_que_houve: 'O desconto da venda não ia para a nota.', o_que_evita: 'Teste da nota com desconto.' },
    ],
  },
  ciclos: {
    lista: [{ id: 3, nome: 'Março, segunda parte', situacao: 'active', projeto: 'Desenvolvimento' }, { id: 4, nome: 'Abril', situacao: 'planning', projeto: 'Desenvolvimento' }],
    ciclo: {
      id: 3, nome: 'Março, segunda parte', meta: 'Fechar os pedidos de nota fiscal', situacao: 'active', de: '2027-03-15', ate: '2027-03-26', cabe: 60, previsto: 72, sem_previsao: 1, passa: true, manutencao: { reservado: 12, usado: 8 },
      tarefas: [t('DEV-41', 'Nota sai sem o desconto', 'doing', { meta: 1 }), t('DEV-42', 'Aviso quando a nota é recusada', 'todo', { horas: null }), t('CHAM-12', 'Relatório de vendas por dia', 'done', { quem: 'beto' })],
      metas: [{ id: 1, texto: 'Nenhuma nota errada por uma semana', situacao: 'open', resultado: null, tarefas: 2, prontas: 1 }],
      dias: ['15', '16', '17', '18', '19'].map((d, i) => ({ dia: `2027-03-${d}`, faltam: i < 3 ? 9 - i * 2 : null, horas: i < 3 ? 30 - i * 5 : null, ideal: 9 - i })),
    },
    planos: [{ id: 3, nome: 'Março, segunda parte', equipe: 'Notas', situacao: 'active', de: '2027-03-15', ate: '2027-03-26', meta: null, tarefas: 3, prontas: 1, espera: [{ id: 'DEV-42', titulo: 'Aviso quando a nota é recusada', de: 'CHAM-15', de_titulo: 'Aviso no celular', de_equipe: 'Aplicativo', de_situacao: 'doing' }] }, { id: 9, nome: 'Março', equipe: 'Aplicativo', situacao: 'active', de: '2027-03-15', ate: '2027-03-26', meta: null, tarefas: 2, prontas: 0, espera: [] }],
    ritmo: { ciclos: [{ nome: 'Fevereiro', tarefas: 11, horas: 52 }, { nome: 'Março, primeira parte', tarefas: 9, horas: 47 }], tarefas: 10, horas: 49.5 },
    equipes: [{ id: 1, nome: 'Notas', projetos: ['DEV'] }], soltas: [{ id: 'DEV-50', titulo: 'Trocar a cor do botão de pagar', horas: 2, prioridade: 'p2' }],
  },
  versoes: {
    produtos: { online: 'Online', instalado: 'Programa instalado' }, empresas, prontas: [{ id: 'DEV-43', titulo: 'Botão de reenviar a nota', situacao: 'review' }],
    fechados: [{ id: 1, de: '2027-03-30', ate: '2027-04-02', motivo: 'fechamento do mês dos clientes' }],
    clientes: [{ business_id: 99, empresa: 'Gráfica Exemplo', produto: 'instalado', numero: '7.40', visto_em: '2027-03-17 08:00:00' }, { business_id: 97, empresa: 'Oficina Modelo', produto: 'online', numero: '2027.03.12', visto_em: null }],
    versoes: [
      { id: 6, produto: 'online', numero: '2027.03.19', urgente: false, situacao: 'planejada', para: '2027-03-19', publicada_em: null, sozinha: false, empresas: null, desfeita_motivo: null, normalizada_em: null, defeitos: 0, falta: ['falta terminar 1 tarefa', 'faltam conferir 3 itens'],
        conferencia: ['Testes passaram', 'Cópia do banco feita', 'Alguém usou a tela como o cliente usa', 'Sei como voltar atrás', 'O aviso ao cliente está pronto'].map((item, i) => ({ item, por: i < 2 ? 'ana' : null, em: i < 2 ? '2027-03-17 09:00:00' : null })),
        tarefas: [{ id: 'DEV-41', titulo: 'Nota sai sem o desconto', situacao: 'doing', tipo: 'bug' }, { id: 'DEV-42', titulo: 'Aviso quando a nota é recusada', situacao: 'review', tipo: 'task' }] },
      { id: 5, produto: 'online', numero: '2027.03.12', urgente: false, situacao: 'publicada', para: null, publicada_em: '2027-03-12 18:30:00', sozinha: true, empresas: [99], desfeita_motivo: null, normalizada_em: null, conferencia: [], defeitos: 1, falta: [], tarefas: [{ id: 'CHAM-12', titulo: 'Relatório de vendas por dia', situacao: 'done', tipo: 'task' }] },
      { id: 4, produto: 'online', numero: '2027.03.05', urgente: true, situacao: 'desfeita', para: null, publicada_em: '2027-03-05 14:00:00', sozinha: false, empresas: null, desfeita_motivo: 'A tela de venda não abria no celular.', normalizada_em: null, conferencia: [], defeitos: 0, falta: [], tarefas: [] },
    ],
  },
  novidades: {
    tipos: { novidade: 'Novidade', manutencao: 'Manutenção', problema: 'Problema no sistema' }, no_cliente: true, empresas, ia: true, versoes: [{ id: 5, numero: '2027.03.12' }],
    lista: [
      { id: 8, tipo: 'novidade', titulo: 'Relatório de vendas por dia', texto: 'Agora dá para ver quanto foi vendido em cada dia do mês.\nFica em Relatórios, na aba Vendas.', modulos: ['Vendas'], inicio: null, fim: null, publicada_em: null, resolvida_em: null, atualizacoes: [], situacao: 'rascunho', para: null, empresas: [], empresas_leram: 0, pessoas_leram: 0 },
      { id: 7, tipo: 'manutencao', titulo: 'Manutenção no sábado', texto: 'O sistema fica fora do ar por uma hora.', modulos: [], inicio: '2027-03-20 22:00:00', fim: '2027-03-20 23:00:00', publicada_em: '2027-03-16 09:00:00', resolvida_em: null, atualizacoes: [{ texto: 'Começa uma hora mais tarde.', created_at: '2027-03-17 09:00:00' }], situacao: 'publicada', para: null, empresas: [], empresas_leram: 2, pessoas_leram: 5 },
    ],
  },
  horas: {
    fechado: false, atos: [{ acao: 'reaberto', motivo: 'faltou uma hora do Beto', created_at: '2027-03-17 09:00:00', quem: 'Ana' }], empresas, eu: 1,
    clientes: [{ id: 99, cliente: 'Gráfica Exemplo', cobra: 510, nao_cobra: 30, pacote: 600, saldo: 90, usado_pct: 85, aviso: true, custo: null }, { id: 97, cliente: 'Oficina Modelo', cobra: 660, nao_cobra: 0, pacote: 600, saldo: -60, usado_pct: 110, aviso: true, custo: null }, { id: 98, cliente: 'Trabalho interno', cobra: 0, nao_cobra: 240, pacote: null, saldo: null, usado_pct: null, aviso: false, custo: null }],
    lancamentos: [
      { id: 1, dia: '2027-03-16', minutos: 90, cobra: true, nota: 'achei o erro do desconto', tarefa: 'DEV-41', tarefa_titulo: 'Nota sai sem o desconto', cliente_id: 99, cliente: 'Gráfica Exemplo', pessoa_id: 1, pessoa: 'Ana Prado', situacao: 'lancada', motivo: null },
      { id: 2, dia: '2027-03-16', minutos: 240, cobra: false, nota: null, tarefa: null, tarefa_titulo: null, cliente_id: 98, cliente: 'Trabalho interno', pessoa_id: 2, pessoa: 'Beto Lima', situacao: 'devolvida', motivo: 'diga em que trabalhou' },
    ],
    previsto: { tarefas: [{ id: 'CHAM-12', titulo: 'Relatório de vendas por dia', previsto: 6, feito: 9.5 }], previsto: 6, feito: 9.5 },
    contratos: [{ id: 99, cliente: 'Gráfica Exemplo', minutos_mes: 600, prazos: { 4: 2 } }],
  },
  medidas: {
    periodo: { entregas: 34, entregas_por_semana: 2.7, dias_ate_entregar: 4.5, no_prazo_pct: 82, versoes: 11, versoes_por_semana: 0.9, versoes_com_problema_pct: 9, horas_ate_normalizar: 1.5, nota_dos_clientes: 4.6, notas: 12, por_semana: [2, 3, 1, 4, 3].map((entregas, i) => ({ semana: `2027-02-${String(8 + i * 4).padStart(2, '0')}`, entregas })) },
    semana: { frase: 'Na semana: 3 tarefas entregues, 1 atrasada e 1 esperando você.', saiu: [t('CHAM-12', 'Relatório de vendas por dia', 'done')], atrasou: [t('DEV-41', 'Nota sai sem o desconto', 'doing', { prazo: '2027-03-15' })], espera: [t('DEV-60', 'Trocar o jeito de calcular a comissão', 'pending_approval', { quem: null })], paradas: [{ ...t('DEV-33', 'Importar o cadastro antigo', 'blocked'), dias: 9 }], versoes: ['2027.03.12'] },
    equipes: [{ id: 1, nome: 'Notas' }, { id: 2, nome: 'Aplicativo' }], sem_dono: [t('DEV-20', 'Busca por telefone', 'todo', { quem: 'carla' })], empresas,
    resultados: [{ id: 'CHAM-12', titulo: 'Relatório de vendas por dia', esperado: 'Metade das ligações pedindo o total do dia', obtido: null }],
  },
  ajustes: {
    catalogo: {
      so_dono_decide: { grupo: 'regra', nome: 'Só você libera o que espera decisão', efeito: 'Outra pessoa da equipe não aprova nem recusa a tarefa que espera você.' },
      papeis: { grupo: 'regra', nome: 'Papéis separados', efeito: 'Cada pessoa só faz, decide ou publica conforme o papel dela. Sem papel marcado, só vê.' },
      tarefa_na_tela: { grupo: 'equipe', nome: 'Criar e mudar tarefa na tela', efeito: 'Nova tarefa, gaveta com situação, prazo, quem faz, comentário e histórico.' },
      regras_prontas: { grupo: 'equipe', nome: 'Regras prontas', efeito: 'Quando a tarefa muda, avisa alguém ou muda outra coisa.' },
      cliente_novidades: { grupo: 'cliente', nome: 'O cliente vê as novidades', efeito: 'Novidades publicadas e avisos de manutenção aparecem dentro do sistema.' },
      cliente_plano: { grupo: 'cliente', nome: 'O cliente vê o plano e apoia', efeito: 'Mostra o que está planejado, só o que você escolheu, e quem quer pode apoiar.' },
    },
    ligados: { tarefa_na_tela: true, cliente_novidades: [99] },
    numeros: { limite_por_pessoa: 3, dias_parada: 5, manutencao_pct: 20, peso_contrato: 0, horas_gravidade_1: 240, horas_gravidade_2: 80, horas_gravidade_3: 24, horas_gravidade_4: 4 },
    pessoas: [{ id: 1, nome: 'Ana Prado', usuario: 'ana', papeis: ['fazer', 'publicar'], horas_semana: 30, equipe_id: 1, dono: false, custo_hora: null }, { id: 2, nome: 'Beto Lima', usuario: 'beto', papeis: [], horas_semana: 0, equipe_id: null, dono: false, custo_hora: null }],
    papeis: { fazer: 'Faz', decidir: 'Decide', publicar: 'Publica' }, equipes: [{ id: 1, nome: 'Notas', projetos: ['DEV'] }], projetos: [{ key: 'DEV', name: 'Desenvolvimento' }],
    regras: [{ id: 1, nome: 'Conferência com o Beto', ligada: true, situacao: 'review', tipo: 'bug', acao: 'quem', valor: 'beto' }],
    acoes: { avisar: 'Avisar', quem: 'Passar para', prioridade: 'Mudar a prioridade para', avisar_travadas: 'Avisar quem esperava por ela' },
    folgas: [{ id: 1, user_id: 2, de: '2027-03-22', ate: '2027-03-26' }], empresas,
  },
};

export const recursos = { tarefa: true, fila: true, ia: true, horas: true, versoes: true, aprovar: false, conferencia: true, dono: true, pessoas: equipe, nomes: { ana: 'Ana Souza', beto: 'Beto Lima' }, pode, modelos: { bug: 'O que acontece:\n', task: 'O que a pessoa consegue fazer depois:\n' }, equipes: [{ id: 1, nome: 'Notas' }, { id: 2, nome: 'Aplicativo' }] };
export const tarefa = {
  id: 'DEV-41', numero: 'DEV-41', titulo: 'Nota sai sem o desconto', detalhes: 'O desconto da venda não vai para a nota.', tipo: 'bug', situacao: 'review', pode_ir: ['doing', 'done', 'blocked'], prioridade: 'p1', modulo: 'Vendas', quem: 'ana', quem_nome: 'Ana Souza', dono_saiu: false,
  prazo: '2027-03-19', horas: 6, extras: { gravidade: 3, impacto: 2, manutencao: false, sensivel: false, como_testado: null, prazo_cliente: '2027-03-22', titulo_publico: null, resultado_esperado: 'Nenhuma nota corrigida à mão' }, conferida: null, aprovacoes: [], clientes: 2, pedidos: 3,
  versao: { produto: 'online', numero: '2027.03.19', situacao: 'planejada', publicada_em: null }, horas_feitas: 3.5, notas: [{ nota: 4, texto: 'Ficou ótimo' }, { nota: 5, texto: null }], travada_por: [], subtarefas: [{ task_id: 'DEV-44', title: 'Teste da nota com desconto', status: 'done' }],
  codigo: [{ action: 'pr_merged', pr_number: 900, branch: null, occurred_at: '2027-03-16 17:00:00' }], comentarios: [{ author: 'beto', body: 'Vi em duas notas.', created_at: '2027-03-16T12:00:00.000000Z' }],
  historico: [{ event_type: 'status_changed', from_value: 'doing', to_value: 'review', author: 'ana', note: null, occurred_at: '2027-03-17T09:00:00.000000Z' }, { event_type: 'created', from_value: null, to_value: null, author: 'beto', note: null, occurred_at: '2027-03-14T09:00:00.000000Z' }],
};
export const fila = {
  previsao: { por_semana: 2.7, datas: { 'DEV-41': { cedo: '2027-03-19', tarde: '2027-03-23' }, 'DEV-42': { cedo: '2027-03-22', tarde: '2027-03-30' } } },
  fila: [
    { id: 'DEV-41', titulo: 'Nota sai sem o desconto', situacao: 'review', quem: 'ana', pontos: 68, na_frente: true, clientes: 2, conta: [{ nome: '2 clientes esperam', pontos: 20 }, { nome: 'Gravidade 4', pontos: 40 }, { nome: 'Prioridade escolhida', pontos: 15 }], divide: 'até 8 h de trabalho, vale 80%' },
    { id: 'DEV-42', titulo: 'Aviso quando a nota é recusada', situacao: 'todo', quem: null, pontos: 10.5, na_frente: false, clientes: 1, conta: [{ nome: '1 cliente espera', pontos: 10 }, { nome: 'Prioridade escolhida', pontos: 5 }], divide: 'sem horas previstas, vale 70%' },
  ],
};
