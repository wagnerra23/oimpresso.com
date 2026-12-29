// As ações das funções da oficina sobre uma OS e um item: o que pedir em cada uma e para onde vai.
// Só monta a pergunta; quem confere permissão, estoque e dinheiro é o servidor.
import type { DetalheOs } from '../../ServiceOrders/_components/detalhe/tipos';
import type { ServiceOrderItemDto } from '../../ServiceOrders/_components/ServiceOrderItemRow';
import { paraEnviar, type Acao, type Campo, type Valores } from './campos';
import type { Opcao } from './EscolhaRemota';
import { reais, sim, type FichaDoItem, type RecursosDaOs } from './tipos';

export const MOTIVOS_DE_PAUSA = ['Esperando peça', 'Esperando aprovação', 'Almoço', 'Fim do turno', 'Outro serviço'];

const pessoa = (d: RecursosDaOs, id: number | null): Opcao | null => (id ? { id, nome: d.nomes.pessoas[id] ?? `Usuário ${id}` } : null);
const contato = (d: RecursosDaOs, id: number | null): Opcao | null => (id ? { id, nome: d.nomes.contatos[id] ?? `Contato ${id}` } : null);
const numero = (v: number | string | null): number | null => (v === null || v === '' ? null : Number(v));
const motivo = (rotulo = 'Motivo'): Campo => ({ nome: 'motivo', rotulo, tipo: 'texto', obrigatorio: true });

/** Os itens da OS como lista de marcar. */
const comoItens = (itens: ServiceOrderItemDto[], comValor: boolean) =>
  itens.map((i) => ({ valor: String(i.id), nome: i.descricao, nota: comValor ? reais(i.valor_total) : undefined }));

export function acoesDaOs(os: DetalheOs, d: RecursosDaOs) {
  const raiz = `ordens-servico/${os.id}`;
  const itens = os.items ?? [];
  const f = d.ficha;
  const ligada = (r: RecursosDaOs['recursos'][number]) => d.recursos.includes(r);
  const fichaDe = (id: number) => d.itens.find((i) => i.id === id)?.ficha;
  const todos = itens.map((i) => String(i.id));
  const recusaSeguranca = (v: Valores) => itens.some((i) => sim(fichaDe(i.id)?.seguranca) && !(v.itens as string[]).includes(String(i.id)));

  return {
    consultor: {
      titulo: 'Quem atende esta OS', confirmar: 'Salvar', url: `${raiz}/ficha`, metodo: 'PATCH',
      campos: [{ nome: 'consultor_id', rotulo: 'Consultor', tipo: 'busca', busca: 'usuario', inicial: pessoa(d, f.consultor_id) }],
    },
    unidade: {
      titulo: 'Trocar a unidade', descricao: 'Quem só trabalha em outra unidade deixa de ver esta OS.', confirmar: 'Trocar', url: `${raiz}/unidade`,
      campos: [{ nome: 'location_id', rotulo: 'Unidade', tipo: 'busca', busca: 'unidade', obrigatorio: true }],
    },
    conversa: {
      titulo: 'Ligar uma conversa do WhatsApp', descricao: 'Fica no histórico da OS, para achar depois o que foi combinado.', confirmar: 'Ligar à OS', url: `${raiz}/conversa`,
      campos: [{ nome: 'conversa_id', rotulo: 'Conversa', tipo: 'busca', busca: 'conversa', obrigatorio: true }],
    },
    socorro: {
      titulo: 'Socorro e horímetro', confirmar: 'Salvar', url: `${raiz}/ficha`, metodo: 'PATCH',
      campos: [
        { nome: 'horimetro', rotulo: 'Horímetro na entrada', tipo: 'decimal', inicial: numero(f.horimetro), ajuda: 'Para máquina ou carro que conta horas.' },
        { nome: 'socorro_local', rotulo: 'Onde foi o socorro', tipo: 'texto', inicial: f.socorro_local ?? '' },
        { nome: 'socorro_km', rotulo: 'Km rodado no socorro', tipo: 'decimal', inicial: numero(f.socorro_km) },
        { nome: 'socorro_saida', rotulo: 'Saiu da oficina', tipo: 'datahora', meia: true, inicial: (f.socorro_saida ?? '').replace(' ', 'T').slice(0, 16) },
        { nome: 'socorro_chegada', rotulo: 'Chegou no local', tipo: 'datahora', meia: true, inicial: (f.socorro_chegada ?? '').replace(' ', 'T').slice(0, 16) },
      ],
    },
    servicoPronto: (servicos: Array<{ id: number; nome: string; total: number | null }>): Acao => ({
      titulo: 'Lançar serviço pronto', descricao: 'As peças e a mão de obra do serviço entram de uma vez.', confirmar: 'Lançar', url: `${raiz}/servico`,
      campos: [{ nome: 'servico_id', rotulo: 'Serviço', tipo: 'lista', obrigatorio: true,
        opcoes: servicos.map((s) => ({ valor: String(s.id), nome: s.total === null ? s.nome : `${s.nome} · ${reais(s.total)}` })) }],
      corpo: (v) => ({ servico_id: Number(v.servico_id) }),
    }),
    separar: { titulo: 'Separar as peças desta OS', descricao: 'O que tem saldo fica reservado para esta OS. O que faltar aparece na lista.', confirmar: 'Separar', url: `${raiz}/separar` },
    cotar: {
      titulo: 'Pedir preço a fornecedores', descricao: 'Abre uma cotação em Compras com as peças marcadas.', confirmar: 'Abrir cotação', url: `${raiz}/cotacao`,
      campos: [
        { nome: 'itens', rotulo: 'Peças', tipo: 'itens', obrigatorio: true, inicial: (d.faltas ?? []).map((x) => String(x.item)), opcoes: comoItens(itens.filter((i) => i.tipo === 'peca' && i.product_id !== null), false) },
        { nome: 'f1', rotulo: 'Fornecedor', tipo: 'busca', busca: 'fornecedor', obrigatorio: true },
        { nome: 'f2', rotulo: 'Segundo fornecedor', tipo: 'busca', busca: 'fornecedor' },
        { nome: 'f3', rotulo: 'Terceiro fornecedor', tipo: 'busca', busca: 'fornecedor' },
      ],
      corpo: (v) => ({ itens: (v.itens as string[]).map(Number), fornecedores: [...new Set([v.f1, v.f2, v.f3].map((x) => (x as Opcao | null)?.id).filter(Boolean))] }),
    },
    relancar: (r: { id: number; descricao: string }): Acao => ({
      titulo: 'Voltar ao orçamento?', descricao: `"${r.descricao}" entra nesta OS com o preço daquela vez.`, confirmar: 'Pôr no orçamento', url: `${raiz}/recusados/${r.id}`,
    }),
    aprovar: {
      titulo: 'Registrar o sim do cliente', descricao: 'Para quem aprovou no balcão, por telefone ou por mensagem.', confirmar: 'Registrar aprovação', url: `${raiz}/aprovacao`,
      campos: [
        { nome: 'nome', rotulo: 'Quem aprovou', tipo: 'texto', obrigatorio: true, max: 120, meia: true, inicial: os.contact?.name ?? '' },
        { nome: 'meio', rotulo: 'Por onde', tipo: 'lista', obrigatorio: true, meia: true, inicial: 'balcao',
          opcoes: [{ valor: 'balcao', nome: 'No balcão' }, { valor: 'telefone', nome: 'Telefone' }, { valor: 'mensagem', nome: 'Mensagem' }, { valor: 'email', nome: 'E-mail' }] },
        ...(ligada('frota') ? [{ nome: 'contact_id', rotulo: 'Contato que aprovou', tipo: 'busca', busca: 'cliente', ajuda: 'Obrigatório quando o contrato tem gestor.' } as Campo] : []),
        { nome: 'itens', rotulo: 'O que foi aprovado', tipo: 'itens', obrigatorio: true, inicial: todos, opcoes: comoItens(itens, d.ve_valores), ajuda: 'O que ficar desmarcado sai da OS e fica guardado como recusado.' },
        { nome: 'ciencia', rotulo: 'Quem está ciente do risco', tipo: 'texto', max: 120, obrigatorio: true, se: recusaSeguranca, ajuda: 'Há item de segurança recusado.' },
      ],
      // Tudo marcado = aprovou tudo: vai sem a lista, como a aprovação do link.
      corpo: (v) => ({ nome: v.nome, meio: v.meio, contact_id: (v.contact_id as Opcao | null | undefined)?.id ?? null,
        itens: (v.itens as string[]).length === todos.length ? null : (v.itens as string[]).map(Number), ciencia: recusaSeguranca(v) ? v.ciencia : null }),
    },
    desconto: {
      titulo: 'Desconto na OS', descricao: 'Dividido entre os itens. Acima do limite da empresa, só o gerente.', confirmar: 'Aplicar desconto', url: `${raiz}/desconto`,
      campos: [{ nome: 'valor', rotulo: 'Valor do desconto', tipo: 'dinheiro', obrigatorio: true, inicial: numero(f.desconto_valor) ?? 0, ajuda: 'Zero tira o desconto que houver.' },
        { ...motivo(), inicial: f.desconto_motivo ?? '' }],
    },
    consumo: { titulo: 'Material de consumo', descricao: 'Estopa, graxa e limpeza: calcula pela regra da empresa e atualiza a linha na OS.', confirmar: 'Calcular', url: `${raiz}/consumo` },
    seguradora: {
      titulo: 'Seguradora e franquia', descricao: 'Na conclusão, a franquia vai para o cliente e o resto para a seguradora.', confirmar: 'Salvar', url: `${raiz}/ficha`, metodo: 'PATCH',
      campos: [{ nome: 'seguradora_id', rotulo: 'Seguradora', tipo: 'busca', busca: 'seguradora', inicial: contato(d, f.seguradora_id) },
        { nome: 'franquia', rotulo: 'Franquia do cliente', tipo: 'dinheiro', inicial: numero(f.franquia) }],
    },
    etapa: {
      titulo: 'Cobrar uma etapa', descricao: 'Cobra já os itens prontos. Eles não entram de novo na conclusão.', confirmar: 'Cobrar etapa', url: `${raiz}/etapa`,
      campos: [{ nome: 'itens', rotulo: 'Itens prontos', tipo: 'itens', obrigatorio: true, opcoes: comoItens(itens.filter((i) => !fichaDe(i.id)?.cobrado_em), d.ve_valores) }],
    },
    complemento: {
      titulo: 'Complemento da seguradora', descricao: 'Serviço a mais que a seguradora aceitou depois da conclusão.', confirmar: 'Cobrar complemento', url: `${raiz}/complemento`,
      campos: [{ nome: 'descricao', rotulo: 'O que foi feito', tipo: 'texto', obrigatorio: true, max: 190 }, { nome: 'valor', rotulo: 'Valor', tipo: 'dinheiro', obrigatorio: true }],
    },
    glosa: {
      titulo: 'A seguradora pagou a menos', confirmar: 'Registrar', url: `${raiz}/glosa`,
      campos: [{ nome: 'valor', rotulo: 'Quanto faltou', tipo: 'dinheiro', obrigatorio: true },
        { nome: 'quem_paga', rotulo: 'Quem fica com a diferença', tipo: 'lista', obrigatorio: true, opcoes: [{ valor: 'cliente', nome: 'Cobrar do cliente' }, { valor: 'oficina', nome: 'A oficina assume' }] }, motivo()],
    },
    entrega: {
      titulo: 'Quem deixa e quem retira', confirmar: 'Salvar', url: `${raiz}/ficha`, metodo: 'PATCH',
      campos: [
        { nome: 'deixado_por', rotulo: 'Deixado por', tipo: 'texto', max: 120, meia: true, inicial: f.deixado_por ?? '' },
        { nome: 'retirado_por', rotulo: 'Retirado por', tipo: 'texto', max: 120, meia: true, inicial: f.retirado_por ?? '' },
        { nome: 'retirada_autorizada_por', rotulo: 'Quem autorizou outra pessoa a retirar', tipo: 'texto', max: 120, inicial: f.retirada_autorizada_por ?? '' },
        { nome: 'objetos_deixados', rotulo: 'Objetos deixados no carro', tipo: 'area', max: 500, inicial: f.objetos_deixados ?? '' },
      ],
    },
    qualidade: {
      titulo: 'Conferência de qualidade', confirmar: 'Registrar', url: `${raiz}/qualidade`,
      campos: [{ nome: 'aprovada', rotulo: 'Resultado', tipo: 'lista', obrigatorio: true, opcoes: [{ valor: 'sim', nome: 'Pode entregar' }, { valor: 'nao', nome: 'Precisa refazer' }] },
        { nome: 'obs', rotulo: 'Observação', tipo: 'area', max: 500 }],
      corpo: (v) => ({ aprovada: v.aprovada === 'sim', obs: v.obs || null }),
    },
    testeDeRua: {
      titulo: 'Teste de rua', confirmar: 'Registrar teste', url: `${raiz}/teste-de-rua`,
      campos: [{ nome: 'km_saida', rotulo: 'Km na saída', tipo: 'inteiro', obrigatorio: true, meia: true, inicial: os.mileage_at_service ? String(os.mileage_at_service) : '' },
        { nome: 'km_volta', rotulo: 'Km na volta', tipo: 'inteiro', obrigatorio: true, meia: true }, { nome: 'obs', rotulo: 'O que foi notado', tipo: 'area', max: 500 }],
    },
    avisarPronto: { titulo: 'Avisar o cliente?', descricao: `${os.contact?.name ?? 'O cliente'} recebe uma mensagem no WhatsApp: o veículo ${os.vehicle?.plate ?? ''} está pronto para retirada.`, confirmar: 'Enviar aviso', url: `${raiz}/avisar-pronto` },
    liberar: { titulo: 'Entregar sem receber', descricao: 'Fica registrado quem liberou, quanto faltava e por quê.', confirmar: 'Liberar entrega', destrutivo: true, url: `${raiz}/liberar-entrega`, campos: [motivo()] },
    ocorrencia: {
      titulo: 'Registrar reclamação', descricao: 'O que foi anotado na entrada vai junto, para comparar.', confirmar: 'Registrar', url: `${raiz}/ocorrencia`,
      campos: [
        { nome: 'tipo', rotulo: 'O que houve', tipo: 'lista', obrigatorio: true, opcoes: [{ valor: 'dano', nome: 'Dano no veículo' }, { valor: 'objeto', nome: 'Objeto sumiu' }] },
        { nome: 'descricao', rotulo: 'Descrição', tipo: 'area', obrigatorio: true, max: 1000 },
        ...((os.laudo_photos ?? []).length === 0 ? [] : (['fotos_entrada', 'fotos_saida'] as const).map((nome): Campo => ({
          nome, rotulo: nome === 'fotos_entrada' ? 'Fotos da entrada' : 'Fotos da saída', tipo: 'itens',
          opcoes: (os.laudo_photos ?? []).map((p, i) => ({ valor: String(p.id), nome: p.label || `Foto ${i + 1}` })),
        }))),
      ],
    },
    retorno: {
      titulo: 'O carro voltou', descricao: 'Abre outra OS ligada a esta.', confirmar: 'Abrir retorno', url: `${raiz}/retorno`,
      campos: [
        { nome: 'itens', rotulo: 'O que voltou com problema', tipo: 'itens', obrigatorio: true,
          opcoes: itens.map((i) => { const g = (d.garantias ?? []).find((x) => x.item === i.id); return { valor: String(i.id), nome: i.descricao, nota: !g ? 'sem garantia' : g.vigente ? `até ${g.ate ?? ''}` : 'vencida' }; }) },
        { nome: 'tipo', rotulo: 'Como atender', tipo: 'lista', obrigatorio: true, inicial: 'garantia', opcoes: [{ valor: 'garantia', nome: 'Na garantia, sem cobrar' }, { valor: 'cobravel', nome: 'Serviço cobrado' }] },
        { ...motivo('O que o cliente contou') },
        { nome: 'confirma_vencida', rotulo: 'Fazer sem cobrar mesmo com a garantia vencida', tipo: 'sim',
          se: (v) => v.tipo === 'garantia' && (v.itens as string[]).some((i) => !(d.garantias ?? []).some((g) => String(g.item) === i && g.vigente)) },
      ],
    },
    pedido: {
      titulo: 'Número do pedido do cliente', descricao: 'Sai na venda e na fatura do mês.', confirmar: 'Salvar', url: `${raiz}/ficha`, metodo: 'PATCH',
      campos: [{ nome: 'pedido_cliente', rotulo: 'Pedido', tipo: 'texto', max: 60, inicial: f.pedido_cliente ?? '' }],
    },
    contestar: {
      titulo: 'O cliente contestou esta OS', descricao: 'Ela fica fora da fatura do mês até ser resolvida.', confirmar: 'Registrar contestação', url: `${raiz}/contestacao`,
      campos: [{ nome: 'quem', rotulo: 'Quem contestou', tipo: 'texto', obrigatorio: true, max: 120 }, { nome: 'motivo', rotulo: 'Motivo', tipo: 'area', obrigatorio: true, max: 500 }],
    },
    resolver: {
      titulo: 'Resolver a contestação', descricao: 'A OS volta para a fatura do mês.', confirmar: 'Resolver', url: `${raiz}/contestacao/resolver`,
      campos: [{ nome: 'resposta', rotulo: 'O que foi combinado', tipo: 'area', obrigatorio: true, max: 500 }],
    },
    planoFeito: (p: { id: number; descricao: string }): Acao => ({
      titulo: 'Feito nesta OS?', descricao: `"${p.descricao}": a contagem do plano recomeça hoje, com o km desta OS.`, confirmar: 'Marcar como feito', url: `${raiz}/planos/${p.id}`,
    }),
    encerrar: {
      titulo: 'Encerrar sem terminar', descricao: 'Cobra só o que foi feito. As outras peças voltam ao estoque.', confirmar: 'Encerrar OS', destrutivo: true, url: `${raiz}/encerrar`,
      campos: [
        { nome: 'itens', rotulo: 'O que foi feito', tipo: 'itens', opcoes: comoItens(itens, d.ve_valores) },
        { nome: 'diag', rotulo: 'Cobrar o diagnóstico', tipo: 'sim' },
        { nome: 'diag_valor', rotulo: 'Valor do diagnóstico', tipo: 'dinheiro', obrigatorio: true, se: (v) => v.diag === true },
        motivo(),
      ],
      corpo: (v) => ({ motivo: v.motivo, itens: (v.itens as string[]).map(Number), ...(v.diag === true ? { diagnostico: { descricao: 'Diagnóstico', valor: v.diag_valor } } : {}) }),
    },
    reabrir: { titulo: 'Reabrir a OS', descricao: 'A cobrança é cancelada e as peças voltam ao estoque. Só o gerente.', confirmar: 'Reabrir', destrutivo: true, url: `${raiz}/reabrir`, campos: [motivo()] },
  } satisfies Record<string, Acao | ((x: never) => Acao)>;
}

/** Os campos do item que as funções ligadas usam. OS fechada só aceita destino da peça velha, posição e série. */
export function detalhesDoItem(osId: number, item: ServiceOrderItemDto, f: FichaDoItem, d: RecursosDaOs): Acao | null {
  const on = (r: RecursosDaOs['recursos'][number]) => d.recursos.includes(r);
  const peca = item.tipo === 'peca';
  const aberta = !d.fechada;
  const fora = on('pecas') && aberta && item.tipo !== 'mao_obra';
  const campos: Campo[] = [
    ...(on('equipe') && aberta ? [
      { nome: 'mecanico_id', rotulo: 'Mecânico', tipo: 'busca', busca: 'usuario', meia: true, inicial: pessoa(d, f.mecanico_id) },
      { nome: 'minutos_previstos', rotulo: 'Tempo previsto, em minutos', tipo: 'inteiro', meia: true, inicial: f.minutos_previstos?.toString() ?? '' },
    ] as Campo[] : []),
    ...(fora && peca ? [
      { nome: 'origem', rotulo: 'De onde vem', tipo: 'lista', meia: true, obrigatorio: true, inicial: f.origem ?? 'estoque',
        opcoes: [{ valor: 'estoque', nome: 'Do estoque' }, { valor: 'encomenda', nome: 'Encomendada' }, { valor: 'cliente', nome: 'O cliente trouxe' }] },
      { nome: 'condicao', rotulo: 'Tipo da peça', tipo: 'lista', meia: true, inicial: f.condicao ?? '',
        opcoes: [{ valor: 'original', nome: 'Original' }, { valor: 'paralela', nome: 'Paralela' }, { valor: 'recondicionada', nome: 'Recondicionada' }, { valor: 'usada', nome: 'Usada' }] },
    ] as Campo[] : []),
    ...(fora ? [
      { nome: 'fornecedor_id', rotulo: peca ? 'Fornecedor' : 'Quem vai fazer', tipo: 'busca', busca: 'fornecedor', meia: true, inicial: contato(d, f.fornecedor_id), se: (v: Valores) => !peca || v.origem !== 'cliente' },
      { nome: 'previsto_para', rotulo: 'Chega em', tipo: 'data', meia: true, inicial: (f.previsto_para ?? '').slice(0, 10), se: (v: Valores) => !peca || v.origem === 'encomenda' },
      ...(d.ve_valores ? [{ nome: 'custo_previsto', rotulo: 'Custo por unidade', tipo: 'dinheiro', meia: true, inicial: numero(f.custo_previsto), se: (v: Valores) => !peca || v.origem !== 'cliente' }] : []),
      ...(d.ve_valores && peca ? [{ nome: 'casco_valor', rotulo: 'Valor do casco', tipo: 'dinheiro', meia: true, inicial: numero(f.casco_valor), se: (v: Valores) => v.origem !== 'cliente' }] : []),
    ] as Campo[] : []),
    ...(on('pecas') && peca ? [{ nome: 'peca_velha', rotulo: 'Peça velha', tipo: 'lista', meia: true, inicial: f.peca_velha ?? '',
      opcoes: [{ valor: 'entregue', nome: 'Entregue ao cliente' }, { valor: 'dispensada', nome: 'Cliente dispensou' }, { valor: 'casco', nome: 'Vai como casco' }, { valor: 'descarte', nome: 'Descarte' }] } as Campo] : []),
    ...(on('garantia') && aberta ? [
      { nome: 'garantia_dias', rotulo: 'Garantia em dias', tipo: 'inteiro', meia: true, inicial: f.garantia_dias?.toString() ?? '', ajuda: `Em branco vale o padrão: ${d.padrao_garantia_dias} dias.` },
      { nome: 'garantia_km', rotulo: 'Garantia em km', tipo: 'inteiro', meia: true, inicial: f.garantia_km?.toString() ?? '' },
    ] as Campo[] : []),
    ...(on('frota') && peca ? [
      { nome: 'posicao', rotulo: 'Posição no veículo', tipo: 'texto', max: 40, meia: true, inicial: f.posicao ?? '' },
      { nome: 'numero_serie', rotulo: 'Número de série', tipo: 'texto', max: 60, meia: true, inicial: f.numero_serie ?? '' },
    ] as Campo[] : []),
    ...(on('orcamento') && aberta ? [{ nome: 'seguranca', rotulo: 'É item de segurança', tipo: 'sim', inicial: sim(f.seguranca), ajuda: 'Se o cliente recusar, alguém precisa se declarar ciente.' } as Campo] : []),
  ];
  if (campos.length === 0) return null;
  const antes = paraEnviar(campos, Object.fromEntries(campos.map((c) => [c.nome, c.inicial ?? (c.tipo === 'sim' ? false : null)])));
  return {
    titulo: item.descricao, descricao: peca ? 'Peça que o cliente trouxe fica sem preço e sem garantia.' : undefined, confirmar: 'Salvar', campos,
    url: `ordens-servico/${osId}/items/${item.id}/ficha`, metodo: 'PATCH',
    // Só o que mudou: regravar a origem ou o preço sem querer mexeria no estoque.
    corpo: (v) => Object.fromEntries(Object.entries(paraEnviar(campos, v)).filter(([k, x]) => x !== antes[k] && !(k === 'origem' && x === 'estoque' && f.origem === null))),
  };
}

/** Ações de um item, na ordem do trabalho: detalhar, começar, receber, devolver. */
export function acoesDoItem(osId: number, item: ServiceOrderItemDto, f: FichaDoItem, d: RecursosDaOs): Array<{ rotulo: string; acao: Acao }> {
  const on = (r: RecursosDaOs['recursos'][number]) => d.recursos.includes(r);
  const url = (x: string) => `ordens-servico/${osId}/items/${item.id}/${x}`;
  const lista: Array<{ rotulo: string; acao: Acao }> = [];
  const detalhes = detalhesDoItem(osId, item, f, d);
  if (detalhes) lista.push({ rotulo: 'Detalhes', acao: detalhes });
  if (on('equipe') && item.tipo !== 'peca') {
    const meu = d.andamento.find((t) => t.item === item.id && t.user_id === d.eu);
    const outro = d.gerente ? d.andamento.find((t) => t.item === item.id && t.user_id !== d.eu) : undefined;
    const quem: Campo[] = d.gerente ? [{ nome: 'user_id', rotulo: 'Mecânico', tipo: 'busca', busca: 'usuario', inicial: pessoa(d, f.mecanico_id), ajuda: 'Em branco, vale para você.' }] : [];
    if (!d.fechada && !meu) lista.push({ rotulo: 'Começar', acao: { titulo: 'Começar o serviço', descricao: item.descricao, confirmar: 'Começar', url: url('iniciar'), campos: quem } });
    const rodando = meu ?? outro;
    if (rodando) {
      const nome = d.nomes.pessoas[rodando.user_id] ?? 'mecânico';
      lista.push({ rotulo: 'Pausar', acao: { titulo: `Pausar o serviço de ${nome}`, confirmar: 'Pausar', url: url('parar'),
        campos: [{ nome: 'motivo', rotulo: 'Por quê', tipo: 'lista', obrigatorio: true, opcoes: MOTIVOS_DE_PAUSA.map((m) => ({ valor: m, nome: m })) }], corpo: (v) => ({ motivo: v.motivo, user_id: rodando.user_id }) } });
      lista.push({ rotulo: 'Terminar', acao: { titulo: `Terminar o serviço de ${nome}?`, descricao: item.descricao, confirmar: 'Terminar', url: url('parar'), corpo: () => ({ user_id: rodando.user_id }) } });
    }
    if (d.fechada && d.gerente && item.tipo === 'mao_obra') lista.push({ rotulo: 'Estornar comissão', acao: { titulo: 'Estornar a comissão', descricao: item.descricao, confirmar: 'Estornar', destrutivo: true, url: url('estornar-comissao'), campos: [{ ...motivo(), max: 120 }] } });
  }
  if (on('pecas')) {
    const espera = !f.recebido_em && (f.origem === 'encomenda' || item.tipo === 'servico_terceiro');
    if (!d.fechada && espera) {
      lista.push({ rotulo: item.tipo === 'peca' ? 'Peça chegou' : 'Serviço voltou', acao: { titulo: item.tipo === 'peca' ? 'A peça chegou' : 'O serviço de fora ficou pronto', descricao: item.descricao, confirmar: 'Registrar chegada', url: url('receber'),
        campos: d.ve_valores ? [{ nome: 'custo', rotulo: 'Quanto custou, por unidade', tipo: 'dinheiro', inicial: numero(f.custo ?? f.custo_previsto) }] : [] } });
    }
    if (item.tipo === 'peca') {
      if (!d.fechada && item.product_id !== null && f.origem !== 'cliente') lista.push({ rotulo: 'Ligar à compra', acao: { titulo: 'Ligar à nota de compra', descricao: 'O custo da peça passa a ser o da compra.', confirmar: 'Ligar', url: url('compra'), campos: [{ nome: 'compra_id', rotulo: 'Compra', tipo: 'busca', busca: 'compra', obrigatorio: true }] } });
      if (!d.fechada && !f.retirada_em) lista.push({ rotulo: 'Entregue ao mecânico', acao: { titulo: 'Quem retirou a peça', descricao: item.descricao, confirmar: 'Registrar', url: url('retirar'), campos: [{ nome: 'user_id', rotulo: 'Mecânico', tipo: 'busca', busca: 'usuario', inicial: pessoa(d, f.mecanico_id), ajuda: 'Em branco, vale para você.' }] } });
      if (Number(f.casco_valor) > 0 && !f.casco_devolvido_em) lista.push({ rotulo: 'Casco devolvido', acao: { titulo: 'O casco voltou para o fornecedor?', descricao: item.descricao, confirmar: 'Marcar como devolvido', url: url('casco'),
        campos: on('casco_fornecedor') ? [{ nome: 'quantidade', rotulo: 'Quantos cascos', tipo: 'decimal', ajuda: 'Em branco, todos os que faltam.' }] : [] } });
      lista.push({ rotulo: 'Veio com defeito', acao: { titulo: 'Peça com defeito', descricao: item.descricao, confirmar: 'Registrar defeito', url: url('defeito'),
        campos: [motivo('Qual defeito'), ...(d.ve_valores ? [{ nome: 'recuperado', rotulo: 'Quanto o fornecedor devolveu', tipo: 'dinheiro' } as Campo] : [])] } });
    }
  }
  return lista;
}
