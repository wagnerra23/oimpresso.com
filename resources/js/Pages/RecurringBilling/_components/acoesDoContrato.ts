// US-RB-072 — as ações do contrato, com os campos de cada uma. O servidor confere tudo de novo
// (`ContratosController::REGRAS`); aqui é só o formulário.

import { MOTIVOS_DE_CANCELAMENTO } from './CancelarAssinaturaDialog';
import { centavosEmReais, type Acao, type Valores } from './contrato';

export interface PlanoDoContrato { id: number; nome: string; centavos: number; ciclo: string }

const desconto = (v: Valores) => v.tipo === 'desconto';

export interface GenteDoContrato { multa_fidelidade?: number; preco_por_licenca_centavos?: number | null; pagador: string | null; revenda: string | null; vendedores: Array<{ id: number; nome: string }> }

export function acoesDoContrato(planos: PlanoDoContrato[], gente: GenteDoContrato): Record<string, Acao & { funcao: string }> {
  return {
    trocar: {
      chave: 'trocar', funcao: 'proporcional', titulo: 'Trocar plano ou licenças', previa: true, confirmar: 'Trocar',
      texto: 'Os dias que faltam do mês já cobrado são acertados na próxima fatura.',
      campos: [
        { nome: 'plan_id', rotulo: 'Plano novo', tipo: 'escolha', opcoes: planos.map((p) => [String(p.id), `${p.nome}, ${centavosEmReais(p.centavos)}`]) },
        { nome: 'licencas', rotulo: 'Licenças', tipo: 'numero' },
        { nome: 'valor_centavos', rotulo: 'Valor combinado', tipo: 'dinheiro', dica: 'Deixe zerado para usar o preço do plano.' },
      ],
    },
    dia: {
      chave: 'dia', funcao: 'proporcional', titulo: 'Trocar o dia de vencimento', previa: true, confirmar: 'Trocar o dia',
      campos: [{ nome: 'dia', rotulo: 'Dia do mês', tipo: 'numero', obrigatorio: true, dica: 'No mês que não tem esse dia, vence no último.' }],
    },
    lancar: {
      chave: 'lancar', funcao: 'itens', titulo: 'Lançar item, desconto ou crédito', confirmar: 'Lançar', umaVez: true,
      campos: [
        { nome: 'tipo', rotulo: 'O que é', tipo: 'escolha', obrigatorio: true, opcoes: [['item', 'Item de todo mês'], ['unico', 'Cobrança de uma vez'], ['desconto', 'Desconto'], ['credito', 'Crédito do cliente']] },
        { nome: 'descricao', rotulo: 'Descrição', tipo: 'texto', obrigatorio: true, dica: 'Aparece para o cliente na fatura.' },
        { nome: 'percentual', rotulo: 'Desconto em %', tipo: 'percentual', quando: desconto },
        { nome: 'valor_centavos', rotulo: 'Valor em reais', tipo: 'dinheiro', quando: (v) => !desconto(v) || !v.percentual },
        { nome: 'vezes', rotulo: 'Em quantas faturas', tipo: 'numero', dica: 'Vazio vale em todas.', quando: (v) => v.tipo === 'desconto' || v.tipo === 'item' },
        { nome: 'a_partir_de', rotulo: 'A partir de', tipo: 'data' },
      ],
    },
    cupom: {
      chave: 'cupom', funcao: 'cupom', titulo: 'Aplicar cupom', confirmar: 'Aplicar',
      campos: [{ nome: 'codigo', rotulo: 'Código', tipo: 'texto', obrigatorio: true }],
    },
    uso: {
      chave: 'uso', funcao: 'itens', titulo: 'Lançar uso do mês', confirmar: 'Lançar', texto: 'Cobra só o que passou da franquia do plano. O mesmo mês não é cobrado duas vezes.',
      campos: [{ nome: 'mes', rotulo: 'Mês', tipo: 'mes', obrigatorio: true }, { nome: 'quantidade', rotulo: 'Quantidade usada', tipo: 'numero', obrigatorio: true }],
    },
    combinar: {
      chave: 'combinar', funcao: 'vigencia', titulo: 'Dados do contrato', confirmar: 'Salvar', texto: 'Apagar um campo tira aquilo do contrato.',
      campos: [
        { nome: 'vigencia_fim', rotulo: 'Vai até', tipo: 'data' },
        { nome: 'renovacao', rotulo: 'No fim', tipo: 'escolha', opcoes: [['automatica', 'Renova sozinho'], ['encerra', 'Para de cobrar']] },
        { nome: 'vigencia_meses', rotulo: 'Renova por quantos meses', tipo: 'numero', quando: (v) => v.renovacao === 'automatica' },
        { nome: 'fidelidade_ate', rotulo: 'Fidelidade até', tipo: 'data' },
        { nome: 'multa_fidelidade_percentual', rotulo: 'Multa por sair antes, em %', tipo: 'percentual', dica: 'Sobre as mensalidades que faltam.' },
        { nome: 'reajuste_indice', rotulo: 'Reajuste', tipo: 'escolha', opcoes: [['ipca', 'IPCA'], ['igpm', 'IGP-M'], ['fixo', 'Percentual combinado'], ['nenhum', 'Sem reajuste']] },
        { nome: 'reajuste_percentual', rotulo: 'Percentual combinado', tipo: 'percentual', quando: (v) => v.reajuste_indice === 'fixo' },
        { nome: 'reajuste_teto', rotulo: 'Teto do reajuste, em %', tipo: 'percentual', dica: 'Se o índice passar disso, vale o teto.', quando: (v) => v.reajuste_indice === 'ipca' || v.reajuste_indice === 'igpm' },
        { nome: 'reajuste_em', rotulo: 'Próximo reajuste em', tipo: 'data' },
        { nome: 'preco_por_licenca_centavos', rotulo: 'Preço por licença', tipo: 'dinheiro', dica: 'Zerado usa a faixa do plano.' },
        { nome: 'pedido_do_cliente', rotulo: 'Número do pedido do cliente', tipo: 'texto' },
        { nome: 'nivel_atendimento', rotulo: 'Atendimento combinado', tipo: 'texto', dica: 'Ex.: resposta em 4 horas úteis.' },
        { nome: 'pagador_contact_id', rotulo: 'Quem paga, se for outro CNPJ', tipo: 'cliente', escolhido: gente.pagador },
        { nome: 'vendedor_id', rotulo: 'Vendedor', tipo: 'escolha', opcoes: gente.vendedores.map((v) => [String(v.id), v.nome]) },
        { nome: 'comissao_percentual', rotulo: 'Comissão do vendedor, em %', tipo: 'percentual', quando: (v) => !!v.vendedor_id },
        { nome: 'revenda_contact_id', rotulo: 'Revenda', tipo: 'cliente', escolhido: gente.revenda },
        { nome: 'repasse_percentual', rotulo: 'Repasse da revenda, em %', tipo: 'percentual', quando: (v) => !!v.revenda_contact_id },
        { nome: 'contrato_principal_id', rotulo: 'Contrato principal (matriz)', tipo: 'numero', dica: 'O número da assinatura da matriz.' },
      ],
    },
    agendar_valor: {
      chave: 'agendar_valor', funcao: 'vigencia', titulo: 'Combinar valor para uma data', confirmar: 'Combinar',
      campos: [{ nome: 'a_partir_de', rotulo: 'A partir de', tipo: 'data', obrigatorio: true }, { nome: 'valor_centavos', rotulo: 'Valor', tipo: 'dinheiro', obrigatorio: true, dica: 'No contrato que cobra por licença, é o preço de cada licença.' }],
    },
    cancelar_no_fim: {
      chave: 'cancelar_no_fim', funcao: 'vigencia', titulo: 'Cancelar no fim do período', confirmar: 'Marcar cancelamento', perigosa: true,
      texto: 'O cliente usa até o fim do que já foi cobrado, e nenhuma fatura nova sai. Dá para desfazer até lá.',
      campos: [{ nome: 'churn_reason', rotulo: 'Motivo', tipo: 'escolha', obrigatorio: true, opcoes: MOTIVOS_DE_CANCELAMENTO.map(([v, r]) => [v, r]) },
        ...((gente.multa_fidelidade ?? 0) > 0 ? [{ nome: 'multa', rotulo: 'Multa de fidelidade', tipo: 'escolha' as const, obrigatorio: true, opcoes: [['cobrar', 'Cobrar'], ['dispensar', 'Dispensar']] as Array<[string, string]>,
          dica: `Sair hoje custa ${centavosEmReais(gente.multa_fidelidade!)}. A fatura sai no dia em que o contrato encerra, pelo que faltar até lá.` }] : [])],
    },
    desistir_do_cancelamento: {
      chave: 'desistir_do_cancelamento', funcao: 'vigencia', titulo: 'Desfazer o cancelamento', confirmar: 'Desfazer', texto: 'O contrato segue como antes.', campos: [],
    },
    reabrir: {
      chave: 'reabrir', funcao: 'vigencia', titulo: 'Reabrir o contrato', confirmar: 'Reabrir', texto: 'O cliente voltou. Os meses fora não são cobrados.',
      campos: [{ nome: 'proxima', rotulo: 'Próxima cobrança', tipo: 'data', obrigatorio: true }],
    },
    oferta: {
      chave: 'oferta', funcao: 'itens', titulo: 'Registrar oferta para o cliente ficar', confirmar: 'Registrar', texto: 'Se ele aceitou e há percentual, o desconto já entra na próxima fatura.',
      campos: [
        { nome: 'oferta', rotulo: 'O que foi oferecido', tipo: 'texto', obrigatorio: true },
        { nome: 'aceita', rotulo: 'O cliente aceitou', tipo: 'simnao' },
        { nome: 'percentual', rotulo: 'Desconto em %', tipo: 'percentual', quando: (v) => v.aceita === true },
        { nome: 'vezes', rotulo: 'Em quantas faturas', tipo: 'numero', quando: (v) => v.aceita === true },
      ],
    },
  };
}
