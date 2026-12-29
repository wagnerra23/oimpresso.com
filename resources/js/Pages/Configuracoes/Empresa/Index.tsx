// @memcofre
//   tela: /business/settings
//   module: Configuracoes
//   stories: thread sistema/playbook/08 (F3-1: Negócio · F3-2: Impostos, Produtos, Contatos · F3-3a: Vendas, Pagamento · F3-3b: Venda no PDV · F3-3c: Compras · F3-4: Painel, Sistema, Prefixos · F3-5a: E-mail, SMS · F3-5b: Pontos de fidelidade, Módulos · F3-5c: Rótulos)
//   permissao: business_settings.access
//
// Configuração da empresa. Atrás da flag `useV2ConfiguracoesEmpresa` (BusinessController::FLAG_EMPRESA_V2);
// desligada, a rota segue na Blade `business/settings`. `?classico=1` abre a Blade mesmo com a flag ligada.
// Charter: ./Index.charter.md · Casos: ./Index.casos.md · RUNBOOK: memory/requisitos/Configuracoes/RUNBOOK-empresa.md
// Âncora de design: prototipo-ui/cowork/Wagner/configuracoes-page.jsx → Empresa()
//
// O salvar (POST /business/update) é substituição total: o que não vem no corpo é zerado. Por isso a tela manda
// o `corpo` inteiro que o servidor montou e só troca os campos das abas que desenha. E-mail e SMS não vêm no corpo
// (guardam senha) e o salvar os preserva.
//
// Produtos: o protótipo mostra só SKU e validade; a Blade tem também marca, categoria, prateleiras, subunidades,
// garantia, 2ª unidade e imagem obrigatória. Ficam todos — tirar seria perder o que o negócio já usa.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Info } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Switch } from '@/Components/ui/switch';
import { Checkbox } from '@/Components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Stack } from '@/Components/layout';
import ConfiguracoesCabecalho from '@/Pages/Configuracoes/_shared/ConfiguracoesCabecalho';
import '../../../../css/cowork-configuracoes-bundle.css';

type Valor = string | number | boolean | null | Valor[] | { [k: string]: Valor };
type Corpo = Record<string, Valor>;
type Lista = Record<string, string>;
interface Opcoes { modulos: Lista; drivers_email: Lista; temas: Lista; moedas: Lista; fusos: Lista; meses: Lista; metodos: Lista; formatos_data: Lista; unidades: Lista; impostos: Lista; comissao: Lista; pagamentos: Lista }
interface AjusteApp { chave: string; rotulo: string; ajuda: string; valor: boolean }
interface Props { corpo: Corpo; logo: string | null; segredos_gravados: string[]; email_superadmin: boolean; app_lojas: AjusteApp[]; opcoes?: Opcoes }

/** Abas na ordem e nos grupos do protótipo. As de PRONTAS estão na tela nova; as outras abrem na Blade. */
const ABAS: { g: string; itens: { id: string; label: string }[] }[] = [
  { g: 'Empresa', itens: [{ id: 'negocio', label: 'Negócio' }, { id: 'imposto', label: 'Impostos' }, { id: 'produto', label: 'Produtos' }, { id: 'contato', label: 'Contatos' }] },
  { g: 'Operação', itens: [{ id: 'venda', label: 'Vendas' }, { id: 'pdv', label: 'Venda no PDV' }, { id: 'compra', label: 'Compras' }, { id: 'pagto', label: 'Pagamento' },
    { id: 'financeiro', label: 'Financeiro' }] },
  { g: 'Sistema', itens: [{ id: 'painel', label: 'Painel' }, { id: 'sistema', label: 'Sistema' }, { id: 'prefixos', label: 'Prefixos' }] },
  { g: 'Integrações', itens: [{ id: 'email', label: 'E-mail' }, { id: 'sms', label: 'SMS' }, { id: 'fidelidade', label: 'Pontos de fidelidade' },
    { id: 'modulos', label: 'Módulos' }, { id: 'rotulos', label: 'Rótulos personalizados' }, { id: 'app_lojas', label: 'App das lojas' }] },
];

// Links que abrem uma aba direto pelo hash. A Blade chamava a aba do PDV de `pos` (Sidebar: `#pos`).
const HASH_DA_BLADE: Record<string, string> = { pos: 'pdv' };

function abaDoHash(): string {
  if (typeof window === 'undefined') return 'negocio';
  const h = decodeURIComponent(window.location.hash.slice(1));
  const id = HASH_DA_BLADE[h] ?? h;
  return ABAS.some((g) => g.itens.some((i) => i.id === id)) ? id : 'negocio';
}

const PRONTAS: Record<string, string> = {
  negocio: 'O que identifica a empresa e como o sistema conta dinheiro, data e quantidade.',
  imposto: 'Dois números fiscais aparecem no cabeçalho de todo documento.',
  produto: 'Como o sistema gera código e trata validade.',
  contato: 'Vale pra cliente novo que não tem limite próprio.',
  venda: 'Padrões de desconto, imposto e comissão de toda venda.',
  // Protótipo: "…na abertura e no fechamento do caixa" — o campo escolhe PDV × todas as telas; o texto mentiria.
  pagto: 'Contagem de cédulas no recebimento em dinheiro.',
  financeiro: 'Lembrete por e-mail ao cliente com título a receber vencido.',
  // Protótipo: + "Larissa trabalha com tudo ligado." — nome de cliente, não vai para a tela de todas as empresas.
  pdv: 'O que o balcão vê na tela de caixa.',
  compra: 'Como a nota do fornecedor entra no estoque.',
  painel: 'O que a tela inicial avisa.',
  sistema: 'Aparência e densidade das listas.',
  prefixos: 'O que vem antes do número de referência de cada documento.',
  email: 'Por onde saem os documentos e as notificações.',
  sms: 'O legado traz Nexmo e Twilio; no Brasil o caminho é gateway próprio por URL.',
  fidelidade: 'Desligado por padrão. Faz sentido em varejo de balcão, não em obra.',
  modulos: 'Desligar um módulo esconde o menu e as telas dele — nada é apagado.',
  rotulos: 'Renomeia campo extra e forma de pagamento pro vocabulário da casa. O que você nomear aqui aparece na fatura e nos formulários.',
  app_lojas: 'O app das lojas lê estes ajustes ao abrir. Cada um passa a valer quando a função chega ao app.',
};

const PRECISOES: Lista = { 0: '0', 1: '1', 2: '2', 3: '3', 4: '4' };
// UC-V425: o unitário vai de 2 a 10 casas (vUnCom da NF-e aceita até 10). Vazio = como antes.
const PRECISOES_UNITARIO: Lista = Object.fromEntries([2, 3, 4, 5, 6, 7, 8, 9, 10].map((n) => [n, String(n)]));
const SIMBOLO: Lista = { before: 'Antes do valor', after: 'Depois do valor' };
const HORA: Lista = { 24: '24 horas', 12: '12 horas' };
const VALIDADE: Lista = { add_expiry: 'Informar a validade', add_manufacturing: 'Informar a fabricação (validade calculada)' };
const AO_VENCER: Lista = { keep_selling: 'Manter vendendo', stop_selling: 'Parar de vender' };
const NENHUM = '__nenhum__';
const PRECO_IMPOSTO: Lista = { includes: 'Com imposto', excludes: 'Sem imposto' };
const ADICAO: Lista = { 0: 'Adiciona linha nova', 1: 'Aumenta a quantidade' };
const ARREDONDA: Lista = { 1: 'Arredondar para o inteiro mais próximo', '0.05': 'Arredondar para 0,05', '0.1': 'Arredondar para 0,10', '0.5': 'Arredondar para 0,50' };
const CALC_COMISSAO: Lista = { invoice_value: 'Sobre o valor da fatura', payment_received: 'Sobre o pagamento recebido' };
const LINHAS: Lista = { 25: '25', 50: '50', 100: '100', 200: '200', 500: '500', 1000: '1000', '-1': 'Todas' };
const PREFIXOS: [string, string][] = [['purchase', 'Compra'], ['purchase_return', 'Devolução de compra'],
  ['purchase_requisition', 'Requisição de compra'], ['purchase_order', 'Ordem de compra'], ['stock_transfer', 'Transferência de estoque'],
  ['stock_adjustment', 'Ajuste de estoque'], ['sell_return', 'Devolução de venda'], ['expense', 'Despesa'], ['contacts', 'Contatos'],
  ['purchase_payment', 'Pagamento de compra'], ['sell_payment', 'Pagamento de venda'], ['expense_payment', 'Pagamento de despesa'],
  ['business_location', 'Local comercial'], ['username', 'Usuário'], ['subscription', 'Assinatura'], ['draft', 'Rascunho'], ['sales_order', 'Pedido de venda']];
// Rótulos (`custom_labels`): [grupo, título, quantos, prefixo da chave, chaves de flag por campo].
const ROTULOS: [string, string, number, string, [string, string][]][] = [
  ['payments', 'Formas de pagamento personalizadas', 7, 'custom_pay_', []],
  ['contact', 'Campos do contato', 10, 'custom_field_', []],
  ['product', 'Campos do produto', 20, 'custom_field_', []],
  ['location', 'Campos do local comercial', 4, 'custom_field_', []],
  ['user', 'Campos do usuário', 4, 'custom_field_', []],
  ['purchase', 'Campos da compra', 4, 'custom_field_', [['required', 'obrigatório']]],
  ['purchase_shipping', 'Campos do frete da compra', 5, 'custom_field_', [['required', 'obrigatório']]],
  ['sell', 'Campos da venda', 4, 'custom_field_', [['required', 'obrigatório']]],
  ['shipping', 'Campos do frete da venda', 5, 'custom_field_', [['required', 'obrigatório'], ['contact_default', 'puxar do contato']]],
  ['types_of_service', 'Campos do tipo de serviço', 6, 'custom_field_', []],
];
const TIPO_CAMPO: Lista = { text: 'Texto', date: 'Data', dropdown: 'Lista' };
// Rótulos: nome de cada campo e nota do grupo, com o texto do protótipo.
const ROTULO_CAMPO: Record<string, string> = {
  payments: 'Personalizada', contact: 'Contato · campo', product: 'Produto · campo', location: 'Local · campo',
  user: 'Usuário · campo', purchase: 'Compra · campo', purchase_shipping: 'Frete da compra · campo', sell: 'Venda · campo',
  shipping: 'Frete da venda · campo', types_of_service: 'Serviço · campo',
};
const ROTULO_NOTA: Record<string, string> = {
  payments: 'Aparecem no caixa junto de dinheiro, cartão e Pix.',
  product: 'O legado abre 20; nomeie só os que a casa usa — campo sem nome não aparece na tela.',
};
const VALIDADE_PONTOS: Lista = { month: 'Meses', year: 'Anos' };
const SMS_SERVICO: Lista = { nexmo: 'Nexmo', twilio: 'Twilio', other: 'Outro (requisição própria)' };
const SMS_METODO: Lista = { get: 'GET', post: 'POST' };
const CEDULAS_EM: Lista = { pos_screen: 'Só no PDV', all_screens: 'Em todas as telas' };
const ATALHOS: [string, string][] = [['express_checkout', 'Finalizar rápido'], ['pay_n_ckeckout', 'Pagar e finalizar'], ['draft', 'Rascunho'],
  ['cancel', 'Cancelar'], ['recent_product_quantity', 'Quantidade do último produto'], ['weighing_scale', 'Balança'],
  ['edit_discount', 'Editar desconto'], ['edit_order_tax', 'Editar imposto do pedido'], ['add_payment_row', 'Nova linha de pagamento'],
  ['finalize_payment', 'Concluir pagamento'], ['add_new_product', 'Novo produto']];
// PDV: os 18 liga/desliga nos 4 blocos do protótipo, com o texto dele. [chave, rótulo, ajuda?]
const PDV_BLOCOS: [string, [string, string, string?][]][] = [
  ['Botões do caixa', [['disable_pay_checkout', 'Esconder “Pagar e finalizar”'], ['disable_draft', 'Esconder rascunho'],
    ['disable_express_checkout', 'Esconder venda expressa'], ['disable_suspend', 'Esconder suspender venda'],
    ['disable_credit_sale_button', 'Esconder venda a prazo']]],
  ['Campos e cálculo', [['disable_discount', 'Esconder desconto'], ['disable_order_tax', 'Esconder imposto do pedido'],
    ['is_pos_subtotal_editable', 'Subtotal editável', 'Deixa digitar o total e recalcular o item.'],
    ['enable_transaction_date', 'Permitir mudar a data da venda']]],
  ['Sugestões e atendimento', [['hide_product_suggestion', 'Esconder sugestão de produto'], ['show_pricing_on_product_sugesstion', 'Mostrar preço na sugestão'],
    ['hide_recent_trans', 'Esconder vendas recentes'], ['inline_service_staff', 'Atendente na linha do item'],
    ['is_service_staff_required', 'Exigir atendente']]],
  ['Impressão e periféricos', [['show_invoice_scheme', 'Mostrar esquema de numeração no caixa'], ['show_invoice_layout', 'Mostrar layout da fatura no caixa'],
    ['print_on_suspend', 'Imprimir ao suspender'], ['enable_weighing_scale', 'Usar balança', 'Lê o código da etiqueta de peso.']]],
];
// Balança: a Blade usa a LISTA [1..n] no Form::select, então o valor gravado é o ÍNDICE (0-based) e o rótulo é índice+1.
// O SellPosController lê `product_sku_length + 1`. Os seletores daqui gravam o índice, igual.
const indices = (n: number): Lista => Object.fromEntries(Array.from({ length: n }, (_, i) => [String(i), String(i + 1)]));
const BALANCA: [string, string, number, string][] = [['product_sku_length', 'Dígitos do SKU', 9, '4'],
  ['qty_length', 'Dígitos inteiros da quantidade', 5, '3'], ['qty_length_decimal', 'Dígitos decimais da quantidade', 4, '2']];

function EmpresaIndex({ corpo: inicial, logo, segredos_gravados, email_superadmin, app_lojas, opcoes }: Props) {
  const [corpo, setCorpo] = useState<Corpo>(inicial);
  const [aba, setAba] = useState('negocio');
  // Depois de montar, para o render do servidor e o do navegador começarem iguais.
  useEffect(() => setAba(abaDoHash()), []);
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [sujo, setSujo] = useState(false);
  const [salvando, setSalvando] = useState(false);

  const texto = (k: string) => (corpo[k] === null || corpo[k] === undefined ? '' : String(corpo[k]));
  const muda = (k: string, v: Valor) => { setCorpo((c) => ({ ...c, [k]: v })); setSujo(true); };
  // `common_settings` guarda chaves soltas; checkbox desmarcado some do objeto, como na Blade.
  const comum = (corpo.common_settings && !Array.isArray(corpo.common_settings) ? corpo.common_settings : {}) as Record<string, Valor>;
  const mudaComum = (k: string, v: Valor) => {
    const { [k]: _fora, ...resto } = comum;
    muda('common_settings', v === null || v === '' ? resto : { ...resto, [k]: v });
  };

  // `pos_settings`: igual à Blade, desmarcar ou esvaziar REMOVE a chave (o salvar substitui o objeto inteiro).
  const pos = (corpo.pos_settings && !Array.isArray(corpo.pos_settings) ? corpo.pos_settings : {}) as Record<string, Valor>;
  const mudaPos = (k: string, v: Valor) => {
    const { [k]: _fora, ...resto } = pos;
    muda('pos_settings', v === null || v === '' || (Array.isArray(v) && v.length === 0) ? resto : { ...resto, [k]: v });
  };
  const textoPos = (k: string) => (pos[k] === null || pos[k] === undefined ? '' : String(pos[k]));

  const salvar = () => {
    setSalvando(true);
    router.post('/business/update', arquivo ? { ...corpo, business_logo: arquivo } : corpo, {
      forceFormData: true, preserveScroll: true,
      onSuccess: () => { setSujo(false); setArquivo(null); },
      onFinish: () => setSalvando(false),
    });
  };

  // Campo do protótipo (Campo/Sel → .cms-field): rótulo pequeno em cima, controle, ajuda embaixo.
  const rotulado = (id: string, rotulo: string, controle: ReactNode, ajuda?: string) => (
    <div key={id} className="cms-field">
      <label htmlFor={id}>{rotulo}</label>
      {controle}
      {ajuda && <small>{ajuda}</small>}
    </div>
  );
  const campo = (k: string, rotulo: string, extra?: { ajuda?: string; tipo?: string }) =>
    rotulado(`emp-${k}`, rotulo, <Input id={`emp-${k}`} type={extra?.tipo ?? 'text'} value={texto(k)} onChange={(e) => muda(k, e.target.value)} />, extra?.ajuda);
  const escolha = (k: string, rotulo: string, lista: Lista | undefined, vazio?: string, ajuda?: string) =>
    rotulado(`emp-${k}`, rotulo, (
      <Select value={texto(k) || (vazio ? NENHUM : '')} onValueChange={(v) => muda(k, v === NENHUM ? '' : v)} disabled={!lista}>
        <SelectTrigger id={`emp-${k}`}><SelectValue placeholder={lista ? 'Escolha…' : 'Carregando…'} /></SelectTrigger>
        <SelectContent>
          {vazio && <SelectItem value={NENHUM}>{vazio}</SelectItem>}
          {Object.entries(lista ?? {}).filter(([v]) => v !== '').map(([v, l]) => <SelectItem key={v} value={v}>{l}</SelectItem>)}
        </SelectContent>
      </Select>
    ), ajuda);
  // Liga/desliga do protótipo (Liga → .pf-liga com o Switch do DS): interruptor à esquerda, título e ajuda à direita.
  const liga = (id: string, rotulo: string, marcado: boolean, onMuda: (v: boolean) => void, ajuda?: string) => (
    <div key={id} className="pf-liga pf-liga-ds">
      <label htmlFor={id} className="cfg-liga">
        <Switch id={id} variant="cowork" checked={marcado} onCheckedChange={onMuda} />
        <span className="cfg-liga-t"><b>{rotulo}</b>{ajuda && <small>{ajuda.charAt(0).toUpperCase() + ajuda.slice(1)}</small>}</span>
      </label>
    </div>
  );
  const ligaCampo = (k: string, rotulo: string, ajuda?: string) => liga(`emp-${k}`, rotulo, !!corpo[k], (v) => muda(k, v), ajuda);
  // Pesquisa depois da entrega (US-SELL-071): objeto `common_settings.sells_pesquisa_entrega` {ativo, nota_baixa}, lido
  // por PesquisaEntregaConfig. Desmarcado tira `ativo` (como o checkbox da Blade) e mantém a nota escolhida.
  const pesquisa = (comum.sells_pesquisa_entrega && !Array.isArray(comum.sells_pesquisa_entrega) ? comum.sells_pesquisa_entrega : {}) as Record<string, Valor>;
  const mudaPesquisa = (k: 'ativo' | 'nota_baixa', v: string | null) => {
    const { [k]: _fora, ...resto } = pesquisa;
    mudaComum('sells_pesquisa_entrega', { nota_baixa: '2', ...resto, ...(v === null ? {} : { [k]: v }) });
  };
  const ligaComum = (k: string, rotulo: string, ajuda?: string) => liga(`emp-cs-${k}`, rotulo, !!comum[k], (v) => mudaComum(k, v ? '1' : null), ajuda);
  const ligaPos = (k: string, rotulo: string, ajuda?: string) => liga(`emp-pos-${k}`, rotulo, !!pos[k], (v) => mudaPos(k, v ? '1' : null), ajuda);
  const campoPos = (k: string, rotulo: string, ajuda?: string) =>
    rotulado(`emp-pos-${k}`, rotulo, <Input id={`emp-pos-${k}`} value={textoPos(k)} onChange={(e) => mudaPos(k, e.target.value)} />, ajuda);
  const escolhaPos = (k: string, rotulo: string, lista: Lista, vazio?: string) =>
    rotulado(`emp-pos-${k}`, rotulo, (
      <Select value={textoPos(k) || (vazio ? NENHUM : '')} onValueChange={(v) => mudaPos(k, v === NENHUM ? null : v)}>
        <SelectTrigger id={`emp-pos-${k}`}><SelectValue placeholder="Escolha…" /></SelectTrigger>
        <SelectContent>
          {vazio && <SelectItem value={NENHUM}>{vazio}</SelectItem>}
          {Object.entries(lista).map(([v, l]) => <SelectItem key={v} value={v}>{l}</SelectItem>)}
        </SelectContent>
      </Select>
    ));
  // Segredo: a tela não recebe o valor. Em branco = mantém o gravado (a chave nem viaja); digitar troca.
  const segredo = (k: string, rotulo: string) =>
    rotulado(`emp-pos-${k}`, rotulo, (
      <Input id={`emp-pos-${k}`} type="password" autoComplete="off" value={textoPos(k)} onChange={(e) => mudaPos(k, e.target.value)}
        placeholder={segredos_gravados.includes(k) ? 'Gravada — digite para trocar' : 'Não informada'} />
    ), 'Para apagar uma chave gravada, use a tela antiga.');
  // Atalhos (`keyboard_shortcuts.pos`) e balança (`weighing_scale_setting`): objetos à parte, gravados inteiros.
  const atalhos = ((corpo.shortcuts as Record<string, Record<string, Valor>> | null)?.pos ?? {}) as Record<string, Valor>;
  const mudaAtalho = (k: string, v: string) => muda('shortcuts', { ...((corpo.shortcuts as Record<string, Valor>) || {}), pos: { ...atalhos, [k]: v } });
  const balanca = (corpo.weighing_scale_setting && !Array.isArray(corpo.weighing_scale_setting) ? corpo.weighing_scale_setting : {}) as Record<string, Valor>;
  // Como a Blade: ao mexer, o objeto vai completo, com os padrões dela nos campos que faltam.
  const mudaBalanca = (k: string, v: string) => muda('weighing_scale_setting', {
    label_prefix: balanca.label_prefix ?? '', ...Object.fromEntries(BALANCA.map(([c, , , p]) => [c, balanca[c] ?? p])), [k]: v });
  const valorBalanca = (k: string, padrao: string) => (balanca[k] === null || balanca[k] === undefined ? padrao : String(balanca[k]));
  // Prefixos: como a Blade, ao mexer o objeto vai com as 17 chaves (vazio onde não há).
  const prefixos = (corpo.ref_no_prefixes && !Array.isArray(corpo.ref_no_prefixes) ? corpo.ref_no_prefixes : {}) as Record<string, Valor>;
  const mudaPrefixo = (k: string, v: string) =>
    muda('ref_no_prefixes', { ...Object.fromEntries(PREFIXOS.map(([c]) => [c, prefixos[c] ?? ''])), [k]: v });
  // E-mail e SMS: objetos gravados inteiros. Campo comum guarda '' (como a Blade); segredo só viaja se digitado.
  const objeto = (campo: string) => (corpo[campo] && !Array.isArray(corpo[campo]) ? corpo[campo] : {}) as Record<string, Valor>;
  const mudaObj = (campo: string, k: string, v: string, eSegredo = false) => {
    const { [k]: _fora, ...resto } = objeto(campo);
    muda(campo, eSegredo && v === '' ? resto : { ...resto, [k]: v });
  };
  const campoObj = (campo: string, k: string, rotulo: string, tipo = 'text') => {
    const o = objeto(campo);
    return rotulado(`emp-${campo}-${k}`, rotulo,
      <Input id={`emp-${campo}-${k}`} type={tipo} value={o[k] == null ? '' : String(o[k])} onChange={(e) => mudaObj(campo, k, e.target.value)} />);
  };
  const segredoObj = (campo: string, prefixo: string, k: string, rotulo: string) => {
    const o = objeto(campo);
    return rotulado(`emp-${campo}-${k}`, rotulo, (
      <Input id={`emp-${campo}-${k}`} type="password" autoComplete="off" value={o[k] == null ? '' : String(o[k])}
        onChange={(e) => mudaObj(campo, k, e.target.value, true)}
        placeholder={segredos_gravados.includes(`${prefixo}.${k}`) ? 'Gravado — digite para trocar' : 'Não informado'} />
    ));
  };
  const escolhaObj = (campo: string, k: string, rotulo: string, lista: Lista | undefined, padrao: string) =>
    rotulado(`emp-${campo}-${k}`, rotulo, (
      <Select value={objeto(campo)[k] == null ? padrao : String(objeto(campo)[k])} onValueChange={(v) => mudaObj(campo, k, v)} disabled={!lista}>
        <SelectTrigger id={`emp-${campo}-${k}`}><SelectValue /></SelectTrigger>
        <SelectContent>{Object.entries(lista ?? {}).map(([v, l]) => <SelectItem key={v} value={v}>{l}</SelectItem>)}</SelectContent>
      </Select>
    ));
  const servicoSms = objeto('sms_settings').sms_service == null ? 'other' : String(objeto('sms_settings').sms_service);
  const usaSuperadmin = !!objeto('email_settings').use_superadmin_settings;
  // Rótulos: objeto gravado inteiro. Texto vazio guarda '' (como a Blade); flag desmarcada some, como checkbox da Blade.
  const [todosProduto, setTodosProduto] = useState(false);
  const rotulos = (corpo.custom_labels && !Array.isArray(corpo.custom_labels) ? corpo.custom_labels : {}) as Record<string, Record<string, Valor>>;
  const grupoRotulo = (g: string) => (rotulos[g] && !Array.isArray(rotulos[g]) ? rotulos[g] : {}) as Record<string, Valor>;
  const mudaRotulo = (g: string, k: string, v: Valor) => {
    const { [k]: _fora, ...resto } = grupoRotulo(g);
    muda('custom_labels', { ...rotulos, [g]: v === null ? resto : { ...resto, [k]: v } });
  };
  // product_cf_details: { "<n>": { type, dropdown_options } } — tipo de cada campo de produto.
  const detalhe = (i: number) => ((grupoRotulo('product_cf_details')[String(i)] ?? {}) as Record<string, Valor>);
  const mudaDetalhe = (i: number, k: string, v: string) => mudaRotulo('product_cf_details', String(i), { ...detalhe(i), [k]: v });
  const modulos = Array.isArray(corpo.enabled_modules) ? (corpo.enabled_modules as string[]) : [];
  const metodosCedula = Array.isArray(pos.enable_cash_denomination_for_payment_methods) ? (pos.enable_cash_denomination_for_payment_methods as string[]) : [];
  // Régua de cobrança (US-FIN-071): `common_settings.financeiro_regua_cobranca` = { ativo, dias }. Os dias
  // vão como o texto digitado ("1, 5, 15"); ReguaCobrancaConfig::de() lê texto ou lista.
  const regua = (comum.financeiro_regua_cobranca && !Array.isArray(comum.financeiro_regua_cobranca)
    ? comum.financeiro_regua_cobranca : {}) as Record<string, Valor>;
  const reguaAtiva = regua.ativo === true || regua.ativo === 1 || regua.ativo === '1';
  const reguaDias = Array.isArray(regua.dias) ? regua.dias.join(', ') : regua.dias == null ? '1, 5, 15' : String(regua.dias);
  // US-FIN-033: `dias_antes` (aviso antes do vencimento) nasce vazio — sem ele, nenhum aviso sai antes.
  const reguaDiasAntes = Array.isArray(regua.dias_antes) ? regua.dias_antes.join(', ') : regua.dias_antes == null ? '' : String(regua.dias_antes);
  // US-FIN-033 · US-RB-059: também por WhatsApp (canal marcado "atende cobrança"); nasce desligado.
  const reguaWhatsapp = regua.whatsapp === true || regua.whatsapp === 1 || regua.whatsapp === '1';
  // US-RB-060: manda a cobrança ao cliente quando ela é emitida; independe dos lembretes, nasce desligado.
  const reguaAoEmitir = regua.ao_emitir === true || regua.ao_emitir === 1 || regua.ao_emitir === '1';
  const mudaRegua = (k: string, v: Valor) => mudaComum('financeiro_regua_cobranca', { ativo: reguaAtiva ? '1' : '0', dias: reguaDias, dias_antes: reguaDiasAntes, whatsapp: reguaWhatsapp ? '1' : '0', ao_emitir: reguaAoEmitir ? '1' : '0', [k]: v });
  // Título de bloco do protótipo (Bloco → .cfg-bloco>h3): o estilo vem do bundle.
  const titulo = (t: string) => <h3>{t}</h3>;
  const rotuloAba = ABAS.flatMap((g) => g.itens).find((i) => i.id === aba)?.label;

  return (
    // Raiz com as classes do protótipo: o bundle cowork-configuracoes só vale dentro de .cfg-page.
    <div className="os-page hrm-page cfg-page" data-screen-label="Configurações · Configuração da empresa">
      <ConfiguracoesCabecalho tela="Configuração da empresa" rota="/business/settings" />

      {/* Corpo do protótipo: rail .fnc-rail + painel .pf-pane (cowork-configuracoes-bundle.css). */}
      <div className="hrm-body">
      <div className="pf-body cfg-body">
        <nav className="fnc-rail pf-rail" data-contract="abas" aria-label="Abas da configuração">
          {ABAS.map((g) => (
            <div key={g.g} className="fnc-rail-dom">
              <span className="fnc-rail-dom-l">{g.g}</span>
              {g.itens.map((i) => i.id in PRONTAS ? (
                <button key={i.id} type="button" data-contract={`aba-${i.id}`} aria-current={aba === i.id ? 'page' : undefined} onClick={() => setAba(i.id)}
                  className={`fnc-rail-g ${aba === i.id ? 'on' : ''}`}><span className="fnc-rail-g-l">{i.label}</span></button>
              ) : (
                <a key={i.id} data-contract={`aba-${i.id}`} href="/business/settings?classico=1" title="Esta aba ainda abre na tela antiga"
                  className="fnc-rail-g"><span className="fnc-rail-g-l">{i.label}</span></a>
              ))}
            </div>
          ))}
        </nav>

        <section className="fnc-pane pf-pane" aria-labelledby="emp-titulo">
          <div className="pf-h">
            <h2 id="emp-titulo">{rotuloAba}</h2>
            <p>{PRONTAS[aba]}</p>
          </div>
          <Deferred data="opcoes" fallback={<p className="pf-form text-sm text-muted-foreground">Carregando opções…</p>}>
            <Stack gap={5} className="pf-form text-sm">
              {aba === 'negocio' && (
                <>
                  <Grid cols={2} gap={3}>
                    {campo('name', 'Nome do negócio *')}
                    {campo('start_date', 'Data de início', { ajuda: `No formato ${texto('date_format') || 'do negócio'}.` })}
                    {campo('default_profit_percent', 'Margem de lucro padrão (%)', { ajuda: 'Usada pra sugerir o preço de venda a partir do custo.' })}
                    {escolha('currency_id', 'Moeda', opcoes?.moedas)}
                    {escolha('currency_symbol_placement', 'Posição do símbolo', SIMBOLO)}
                    {escolha('time_zone', 'Fuso horário', opcoes?.fusos)}
                    {escolha('fy_start_month', 'Mês que abre o exercício', opcoes?.meses)}
                    {escolha('accounting_method', 'Método de custo', opcoes?.metodos)}
                    {campo('transaction_edit_days', 'Dias para editar uma transação', { tipo: 'number', ajuda: 'Depois disso, a venda ou compra só muda com estorno.' })}
                    {escolha('date_format', 'Formato de data', opcoes?.formatos_data)}
                    {escolha('time_format', 'Formato de hora', HORA)}
                    {escolha('currency_precision', 'Casas decimais do valor', PRECISOES)}
                    {escolha('quantity_precision', 'Casas decimais da quantidade', PRECISOES, undefined, 'Cálculo por m² costuma pedir 3.')}
                    {escolha('unit_price_precision', 'Casas decimais do preço unitário', PRECISOES_UNITARIO, 'Como o valor (padrão)',
                      'Vale na venda e na nota; os totais seguem com 2 casas. Nota de importação costuma pedir mais.')}
                  </Grid>
                  <Stack gap={2} className="cfg-bloco">
                    {titulo('Logo do negócio')}
                    {/* Bloco do logo do protótipo (.cfg-logo). Texto do limite: o do servidor (document_size_limit = 5 MB, qualquer imagem);
                        o protótipo dizia "PNG ou JPG até 1 MB". Sem "Remover": o salvar não apaga logo. */}
                    <div className="cfg-logo">
                      <span className="cfg-logo-box" aria-hidden="true">
                        {logo ? <img src={logo} alt="" className="max-h-full max-w-full" /> : texto('name').slice(0, 2).toUpperCase()}
                      </span>
                      <div className="cfg-logo-t">
                        <b>{arquivo ? arquivo.name : logo ? 'Logo enviado' : 'Nenhum arquivo enviado'}</b>
                        <small>Imagem até 5 MB. Sai no cabeçalho da fatura quando o layout pede logo.</small>
                        <span>
                          <Button asChild size="sm" variant="outline">
                            <label>
                              Enviar arquivo
                              <input type="file" accept="image/*" className="sr-only"
                                onChange={(e) => { setArquivo(e.target.files?.[0] ?? null); setSujo(true); }} />
                            </label>
                          </Button>
                        </span>
                      </div>
                    </div>
                  </Stack>
                  <Stack gap={2} className="cfg-bloco">
                    {titulo('Códigos da empresa na nota')}
                    <Grid cols={2} gap={3}>
                      {campo('code_label_1', 'Nome do código 1')}
                      {campo('code_1', 'Código 1')}
                      {campo('code_label_2', 'Nome do código 2')}
                      {campo('code_2', 'Código 2')}
                    </Grid>
                  </Stack>
                  {ligaComum('is_enabled_export', 'Permitir exportar listas', 'Botões de Excel, CSV e PDF nas tabelas.')}
                </>
              )}

              {aba === 'imposto' && (
                <>
                  <Grid cols={2} gap={3}>
                    {campo('tax_label_1', 'Nome do imposto 1')}
                    {campo('tax_number_1', 'Número do imposto 1')}
                    {campo('tax_label_2', 'Nome do imposto 2')}
                    {campo('tax_number_2', 'Número do imposto 2')}
                  </Grid>
                  {ligaCampo('enable_inline_tax', 'Imposto por item', 'escolher o imposto em cada linha da compra e da venda.')}
                  <p className="pf-nota">Alíquota, CFOP, NCM e CST ficam em NF-e Brasil — aqui só os números que aparecem impressos.</p>
                </>
              )}

              {aba === 'produto' && (
                <>
                  <Grid cols={2} gap={3}>
                    {campo('sku_prefix', 'Prefixo do SKU', { ajuda: 'Entra antes do número quando o SKU é automático.' })}
                    {escolha('default_unit', 'Unidade padrão', opcoes?.unidades, 'Nenhuma')}
                  </Grid>
                  {ligaCampo('enable_product_expiry', 'Controlar validade do produto', 'Liga data de validade na compra e no estoque.')}
                  {!!corpo.enable_product_expiry && (
                    <Grid cols={2} gap={3}>
                      {escolha('expiry_type', 'Como informar', VALIDADE)}
                      {escolha('on_product_expiry', 'Ao vencer', AO_VENCER, undefined, '“Parar de vender” bloqueia o item no caixa a partir da data.')}
                      {texto('on_product_expiry') === 'stop_selling' && campo('stop_selling_before', 'Parar quantos dias antes', { tipo: 'number' })}
                    </Grid>
                  )}
                  <Stack gap={2} className="cfg-bloco">
                    {titulo('O que o cadastro de produto mostra')}
                    {ligaCampo('enable_brand', 'Marca')}
                    {ligaCampo('enable_category', 'Categoria')}
                    {ligaCampo('enable_sub_category', 'Subcategoria')}
                    {ligaCampo('enable_price_tax', 'Preço com imposto')}
                    {ligaCampo('enable_sub_units', 'Subunidades')}
                    {ligaComum('enable_secondary_unit', 'Segunda unidade')}
                    {ligaCampo('enable_racks', 'Prateleira')}
                    {ligaCampo('enable_row', 'Linha da prateleira')}
                    {ligaCampo('enable_position', 'Posição na prateleira')}
                    {ligaComum('enable_product_warranty', 'Garantia')}
                    {ligaComum('is_product_image_required', 'Imagem obrigatória')}
                  </Stack>
                </>
              )}

              {aba === 'venda' && (
                <>
                  <Grid cols={2} gap={3}>
                    {campo('default_sales_discount', 'Desconto padrão (%)')}
                    {escolha('default_sales_tax', 'Imposto padrão da venda', opcoes?.impostos, 'Nenhum')}
                    {escolha('sell_price_tax', 'Preço de venda', PRECO_IMPOSTO)}
                    {escolha('item_addition_method', 'Ao repetir um item', ADICAO)}
                    {escolhaPos('amount_rounding_method', 'Arredondamento do total', ARREDONDA, 'Não arredondar')}
                    {escolha('sales_cmsn_agnt', 'Comissão', opcoes?.comissao, 'Desativado')}
                    {/* Como no protótipo, o cálculo só aparece com comissão ligada. As opções são as do campo (fatura × recebido). */}
                    {texto('sales_cmsn_agnt') !== '' && escolhaPos('cmmsn_calculation_type', 'Cálculo da comissão', CALC_COMISSAO)}
                  </Grid>
                  <Stack gap={2} className="cfg-bloco">
                    {titulo('Regras da venda')}
                    {ligaPos('enable_msp', 'Respeitar preço mínimo de venda', 'Bloqueia desconto abaixo do MSP do produto.')}
                    {ligaPos('allow_overselling', 'Vender sem estoque', 'Deixa faturar item com saldo negativo — comum em serviço.')}
                    {/* A chave gravada é a do bloqueio: sem ela, a venda avisa e passa (US-SELL-088). */}
                    {liga('emp-pos-bloquear_peca_reservada', 'Vender peça reservada', !pos.bloquear_peca_reservada, (v) => mudaPos('bloquear_peca_reservada', v ? null : '1'),
                      'Ligado, a venda avisa quando passa do disponível e deixa gravar. Desligado, recusa a venda que usa peça reservada para outra venda ou OS.')}
                    {modulos.includes('modifiers') && ligaPos('insumo_adicional_pelo_cadastro', 'Rascunho baixa o insumo do adicional pelo cadastro atual',
                      'Desligado, o rascunho ou orçamento que vira venda baixa a quantidade do dia em que foi salvo.')}
                    {ligaPos('bloquear_venda_preco_zero_app', 'Bloquear venda com preço zero no app', 'O app das lojas não fecha venda com item a R$ 0,00.')}
                    {ligaPos('enable_sales_order', 'Usar pedido de venda', 'Pedido antes da venda, com faturamento parcial.')}
                    {ligaPos('is_pay_term_required', 'Exigir prazo de pagamento', 'Não fecha venda a prazo sem prazo informado.')}
                    {ligaPos('is_commission_agent_required', 'Exigir comissionado', 'Toda venda tem que ter um responsável pela comissão.')}
                    {/* A ajuda do protótipo ("aqui é Pix e boleto") não vale: o link usa as chaves Razorpay/Stripe abaixo. */}
                    {ligaPos('enable_payment_link', 'Link de pagamento no documento', 'Usa as chaves do Razorpay ou do Stripe deste bloco.')}
                    <Grid cols={2} gap={3}>
                      {campoPos('razor_pay_key_id', 'Razorpay · Key ID')}
                      {segredo('razor_pay_key_secret', 'Razorpay · Key Secret')}
                      {campoPos('stripe_public_key', 'Stripe · chave pública')}
                      {segredo('stripe_secret_key', 'Stripe · chave secreta')}
                    </Grid>
                  </Stack>
                  <Stack gap={2} className="cfg-bloco">
                    {titulo('Pesquisa de satisfação')}
                    {liga('emp-cs-pesquisa-ativo', 'Enviar pesquisa 2 dias depois da entrega', !!pesquisa.ativo, (v) => mudaPesquisa('ativo', v ? '1' : null),
                      'Nota baixa abre um atendimento no CRM para o vendedor.')}
                    <Grid cols={2} gap={3}>
                      {rotulado('emp-cs-pesquisa-nota', 'Nota baixa abre atendimento quando for até', (
                        <Select value={String(pesquisa.nota_baixa ?? '2')} onValueChange={(v) => mudaPesquisa('nota_baixa', v)}>
                          <SelectTrigger id="emp-cs-pesquisa-nota"><SelectValue /></SelectTrigger>
                          <SelectContent>
                            {['1', '2', '3', '4'].map((n) => <SelectItem key={n} value={n}>{n}</SelectItem>)}
                          </SelectContent>
                        </Select>
                      ), 'Escala de 1 a 5.')}
                    </Grid>
                  </Stack>
                </>
              )}

              {aba === 'pdv' && (
                <>
                  {PDV_BLOCOS.map(([t, itens]) => (
                    <Stack key={t} gap={2} className="cfg-bloco">
                      {titulo(t)}
                      {itens.map(([k, l, a]) => ligaPos(k, l, a))}
                    </Stack>
                  ))}
                  {/* Protótipo: a balança só aparece com "Usar balança" ligado; o que está gravado não muda. */}
                  {!!pos.enable_weighing_scale && (
                  <Stack gap={2} className="cfg-bloco">
                    {titulo('Balança de código de barras')}
                    <Grid cols={2} gap={3}>
                      {rotulado('emp-balanca-label_prefix', 'Prefixo da etiqueta',
                        <Input id="emp-balanca-label_prefix" value={balanca.label_prefix == null ? '' : String(balanca.label_prefix)}
                          onChange={(e) => mudaBalanca('label_prefix', e.target.value)} />, 'Em branco se a balança não usa prefixo.')}
                      {BALANCA.map(([k, l, n, p]) => rotulado(`emp-balanca-${k}`, l, (
                        <Select value={valorBalanca(k, p)} onValueChange={(v) => mudaBalanca(k, v)}>
                          <SelectTrigger id={`emp-balanca-${k}`}><SelectValue /></SelectTrigger>
                          <SelectContent>{Object.entries(indices(n)).map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}</SelectContent>
                        </Select>
                      )))}
                    </Grid>
                  </Stack>
                  )}
                  <Stack gap={2} className="cfg-bloco">
                    {titulo('Atalhos de teclado')}
                    <p className="cfg-p">Ex.: ctrl+shift+b, ctrl+h. Em branco = sem atalho.</p>
                    <div className="cfg-prefixos">
                      {ATALHOS.map(([k, l]) => rotulado(`emp-atalho-${k}`, l,
                        <Input id={`emp-atalho-${k}`} className="mono" value={atalhos[k] == null ? '' : String(atalhos[k])} onChange={(e) => mudaAtalho(k, e.target.value)} />))}
                    </div>
                  </Stack>
                </>
              )}

              {aba === 'compra' && (
                <>
                  {ligaCampo('purchase_in_diff_currency', 'Comprar em outra moeda')}
                    {!!corpo.purchase_in_diff_currency && (
                      <Grid cols={2} gap={3}>
                        {escolha('purchase_currency_id', 'Moeda da compra', opcoes?.moedas)}
                        {/* type=number como na Blade: o salvar grava a taxa crua (sem num_uf), então ela tem de chegar com ponto decimal. */}
                        {campo('p_exchange_rate', 'Taxa de câmbio', { tipo: 'number', ajuda: '1 unidade da moeda da compra em reais.' })}
                      </Grid>
                    )}
                  <Stack gap={2} className="cfg-bloco">
                    {titulo('Regras da compra')}
                    {ligaCampo('enable_editing_product_from_purchase', 'Editar produto direto na compra')}
                    {ligaCampo('enable_purchase_status', 'Usar situação da compra', 'Pedida · recebida · parcial.')}
                    {ligaCampo('enable_lot_number', 'Controlar número de lote')}
                    {ligaComum('enable_purchase_order', 'Usar ordem de compra')}
                    {ligaComum('enable_purchase_requisition', 'Usar requisição de compra', 'Pedido interno antes da ordem.')}
                  </Stack>
                </>
              )}

              {aba === 'painel' && (
                <Grid cols={2} gap={3}>
                  {campo('stock_expiry_alert_days', 'Avisar validade com quantos dias', { tipo: 'number', ajuda: 'Em branco, o salvar usa 30.' })}
                </Grid>
              )}

              {aba === 'sistema' && (
                <>
                  <Grid cols={2} gap={3}>
                    {escolha('theme_color', 'Cor do tema', opcoes?.temas, 'Padrão')}
                    {rotulado('emp-cs-default_datatable_page_entries', 'Linhas por página nas tabelas', (
                      <Select value={comum.default_datatable_page_entries == null ? '25' : String(comum.default_datatable_page_entries)}
                        onValueChange={(v) => mudaComum('default_datatable_page_entries', v)}>
                        <SelectTrigger id="emp-cs-default_datatable_page_entries"><SelectValue /></SelectTrigger>
                        <SelectContent>{Object.entries(LINHAS).map(([v, l]) => <SelectItem key={v} value={v}>{l}</SelectItem>)}</SelectContent>
                      </Select>
                    ))}
                  </Grid>
                  {ligaCampo('enable_tooltip', 'Mostrar textos de ajuda', 'As dicas de interrogação ao lado dos campos.')}
                </>
              )}

              {aba === 'prefixos' && (
                <>
                  <div className="cfg-prefixos">
                    {PREFIXOS.map(([k, l]) => rotulado(`emp-prefixo-${k}`, l,
                      <Input id={`emp-prefixo-${k}`} className="mono" value={prefixos[k] == null ? '' : String(prefixos[k])} onChange={(e) => mudaPrefixo(k, e.target.value)} />))}
                  </div>
                  <p className="pf-nota">Mudar prefixo não renumera o que já existe — a compra CP0148 continua CP0148.</p>
                </>
              )}

              {aba === 'email' && (
                <>
                  {email_superadmin && liga('emp-email-superadmin', 'Usar o servidor do sistema', usaSuperadmin,
                    (v) => mudaObj('email_settings', 'use_superadmin_settings', v ? '1' : '', true), 'Sem configurar nada: o envio sai pela infra do oimpresso.')}
                  {!usaSuperadmin && (
                    <Grid cols={2} gap={3}>
                      {escolhaObj('email_settings', 'mail_driver', 'Driver', opcoes?.drivers_email, 'smtp')}
                      {campoObj('email_settings', 'mail_host', 'Servidor')}
                      {campoObj('email_settings', 'mail_port', 'Porta')}
                      {campoObj('email_settings', 'mail_encryption', 'Criptografia')}
                      {campoObj('email_settings', 'mail_username', 'Usuário')}
                      {segredoObj('email_settings', 'email', 'mail_password', 'Senha')}
                      {campoObj('email_settings', 'mail_from_address', 'Enviar de', 'email')}
                      {campoObj('email_settings', 'mail_from_name', 'Nome do remetente')}
                    </Grid>
                  )}
                  <p className="pf-nota">O corpo de cada mensagem fica em <a className="cfg-link" href="/notification-templates">Modelos de notificação</a>.</p>
                  <p className="pf-nota">Senha em branco mantém a gravada. Para apagá-la ou enviar um e-mail de teste, use a tela antiga.</p>
                </>
              )}

              {aba === 'sms' && (
                <>
                  <Grid cols={2} gap={3}>{escolhaObj('sms_settings', 'sms_service', 'Serviço', SMS_SERVICO, 'other')}</Grid>
                  {servicoSms === 'nexmo' && (
                    <Grid cols={2} gap={3}>
                      {campoObj('sms_settings', 'nexmo_key', 'Chave')}
                      {segredoObj('sms_settings', 'sms', 'nexmo_secret', 'Segredo')}
                      {campoObj('sms_settings', 'nexmo_from', 'Remetente')}
                    </Grid>
                  )}
                  {servicoSms === 'twilio' && (
                    <Grid cols={2} gap={3}>
                      {campoObj('sms_settings', 'twilio_sid', 'Conta (SID)')}
                      {segredoObj('sms_settings', 'sms', 'twilio_token', 'Token')}
                      {campoObj('sms_settings', 'twilio_from', 'Remetente')}
                    </Grid>
                  )}
                  {servicoSms === 'other' && (
                    <>
                      <Grid cols={2} gap={3}>
                        {campoObj('sms_settings', 'url', 'URL do gateway')}
                        {escolhaObj('sms_settings', 'request_method', 'Método', SMS_METODO, 'post')}
                        {campoObj('sms_settings', 'send_to_param_name', 'Parâmetro do destinatário')}
                        {campoObj('sms_settings', 'msg_param_name', 'Parâmetro da mensagem')}
                      </Grid>
                      <Stack gap={2} className="cfg-bloco">
                        {titulo('Cabeçalhos da requisição')}
                        <Grid cols={2} gap={3}>
                          {[1, 2, 3].flatMap((i) => [campoObj('sms_settings', `header_${i}`, `Cabeçalho ${i} · chave`),
                            segredoObj('sms_settings', 'sms', `header_val_${i}`, `Cabeçalho ${i} · valor`)])}
                        </Grid>
                      </Stack>
                      <Stack gap={2} className="cfg-bloco">
                        {titulo('Parâmetros extras')}
                        <p className="cfg-p">O legado abre dez pares — a maioria dos gateways brasileiros usa dois ou três.</p>
                        <Grid cols={2} gap={3}>
                          {Array.from({ length: 10 }, (_, j) => j + 1).flatMap((i) => [campoObj('sms_settings', `param_${i}`, `Parâmetro ${i} · chave`),
                            segredoObj('sms_settings', 'sms', `param_val_${i}`, `Parâmetro ${i} · valor`)])}
                        </Grid>
                      </Stack>
                    </>
                  )}
                  <p className="pf-nota">O WhatsApp resolve a maior parte dos avisos — o SMS fica pra quem não tem app.</p>
                  <p className="pf-nota">Valores de cabeçalho e parâmetro podem carregar o token da API e não vêm para esta tela: em branco mantém o gravado. Para apagar ou testar o envio, use a tela antiga.</p>
                </>
              )}

              {aba === 'rotulos' && (
                <>
                  {ROTULOS.map(([g, t, n, prefixo, flags]) => (
                    <Stack key={g} gap={2} className="cfg-bloco">
                      <h3>
                        {t}
                        {g === 'product' && (
                          <button type="button" className="cfg-mini-link" onClick={() => setTodosProduto((v) => !v)}>{todosProduto ? 'mostrar 4' : `mostrar todos os ${n}`}</button>
                        )}
                      </h3>
                      {ROTULO_NOTA[g] && <p className="cfg-p">{ROTULO_NOTA[g]}</p>}
                      <div className="cfg-prefixos">
                        {Array.from({ length: g === 'product' && !todosProduto ? 4 : n }, (_, j) => j + 1).map((i) => {
                          const k = `${prefixo}${i}`;
                          const valor = grupoRotulo(g)[k];
                          return (
                            <div key={k} className="cfg-rot">
                              {rotulado(`emp-rot-${g}-${i}`, `${ROTULO_CAMPO[g]} ${i}`,
                                <Input id={`emp-rot-${g}-${i}`} value={valor == null ? '' : String(valor)} onChange={(e) => mudaRotulo(g, k, e.target.value)} />)}
                              {/* Obrigatório / puxar do contato: caixas .cfg-ck do protótipo. */}
                              {flags.map(([f, l]) => {
                                const marcado = !!grupoRotulo(g)[`is_custom_field_${i}_${f}`];
                                return (
                                  <label key={f} htmlFor={`emp-rot-${g}-${f}-${i}`} className={`cfg-ck ${marcado ? 'on' : ''}`}>
                                    <Checkbox id={`emp-rot-${g}-${f}-${i}`} checked={marcado}
                                      onCheckedChange={(v) => mudaRotulo(g, `is_custom_field_${i}_${f}`, v === true ? '1' : null)} />
                                    {l}
                                  </label>
                                );
                              })}
                              {g === 'product' && rotulado(`emp-rot-tipo-${i}`, 'Tipo', (
                                <Select value={detalhe(i).type ? String(detalhe(i).type) : NENHUM} onValueChange={(v) => mudaDetalhe(i, 'type', v === NENHUM ? '' : v)}>
                                  <SelectTrigger id={`emp-rot-tipo-${i}`}><SelectValue /></SelectTrigger>
                                  <SelectContent>
                                    <SelectItem value={NENHUM}>Texto (padrão)</SelectItem>
                                    {Object.entries(TIPO_CAMPO).map(([v, l]) => <SelectItem key={v} value={v}>{l}</SelectItem>)}
                                  </SelectContent>
                                </Select>
                              ), detalhe(i).type === 'dropdown' ? 'As opções vão uma por linha.' : undefined)}
                              {g === 'product' && detalhe(i).type === 'dropdown' && (
                                <Textarea aria-label={`Opções do campo ${i}`} rows={2} placeholder="Uma opção por linha"
                                  value={detalhe(i).dropdown_options == null ? '' : String(detalhe(i).dropdown_options)}
                                  onChange={(e) => mudaDetalhe(i, 'dropdown_options', e.target.value)} />
                              )}
                            </div>
                          );
                        })}
                      </div>
                    </Stack>
                  ))}
                  <p className="pf-nota">Campo sem nome não aparece em tela nenhuma — é assim que o legado esconde os 20 do produto.</p>
                </>
              )}

              {aba === 'fidelidade' && (
                <>
                  {ligaCampo('enable_rp', 'Usar pontos de fidelidade')}
                  {!!corpo.enable_rp && (
                    <Grid cols={2} gap={3}>
                      {campo('rp_name', 'Nome do programa')}
                      {campo('amount_for_unit_rp', 'Valor que vale 1 ponto (R$)', { ajuda: 'Ex.: 1,00 = cada 1,00 vendido rende 1 ponto.' })}
                      {campo('min_order_total_for_rp', 'Mínimo do pedido pra pontuar (R$)')}
                      {campo('max_rp_per_order', 'Máximo de pontos por pedido', { tipo: 'number', ajuda: 'Em branco = sem teto.' })}
                      {campo('redeem_amount_per_unit_rp', 'Quanto vale 1 ponto no resgate (R$)')}
                      {campo('min_redeem_point', 'Mínimo de pontos pra resgatar', { tipo: 'number' })}
                      {campo('min_order_total_for_redeem', 'Mínimo do pedido pra resgatar (R$)')}
                      {campo('max_redeem_point', 'Máximo de pontos por resgate', { tipo: 'number', ajuda: 'Em branco = sem teto.' })}
                      {/* O protótipo usa uma lista fixa (6/12/24 meses); o campo grava número + unidade, então ficam os dois. */}
                      {campo('rp_expiry_period', 'Validade dos pontos', { tipo: 'number', ajuda: 'Em branco = não vencem.' })}
                      {escolha('rp_expiry_type', 'Contada em', VALIDADE_PONTOS)}
                    </Grid>
                  )}
                </>
              )}

              {aba === 'modulos' && (
                <>
                  <div className="cfg-mods">
                    {Object.entries(opcoes?.modulos ?? {}).map(([k, l]) => (
                      <label key={k} htmlFor={`emp-modulo-${k}`} className={`cfg-mod ${modulos.includes(k) ? 'on' : ''}`}>
                        <Checkbox id={`emp-modulo-${k}`} checked={modulos.includes(k)}
                          onCheckedChange={(v) => muda('enabled_modules', v === true ? [...modulos, k] : modulos.filter((x) => x !== k))} />
                        <span>{l}</span>
                      </label>
                    ))}
                  </div>
                  <p className="pf-nota">Quem contrata módulo por plano é a <a className="cfg-link" href="/subscription">assinatura de pacote</a> — aqui só liga o que o plano já permite.</p>
                </>
              )}

              {aba === 'pagto' && (
                <>
                  <Grid cols={2} gap={3}>
                    {campoPos('cash_denominations', 'Cédulas e moedas', 'Separe por vírgula, na ordem que aparece na contagem.')}
                    {escolhaPos('enable_cash_denomination_on', 'Contar dinheiro em', CEDULAS_EM)}
                  </Grid>
                  <Stack gap={2} className="cfg-bloco">
                    {titulo('Para quais formas')}
                    {Object.entries(opcoes?.pagamentos ?? {}).map(([k, l]) => liga(`emp-cedula-${k}`, l, metodosCedula.includes(k),
                      (v) => mudaPos('enable_cash_denomination_for_payment_methods', v ? [...metodosCedula, k] : metodosCedula.filter((x) => x !== k))))}
                  </Stack>
                  {/* Ajuda do protótipo ("não fecha o caixa…") descreve outra regra: o campo confere a contagem no recebimento. */}
                  {ligaPos('cash_denomination_strict_check', 'Conferência estrita', 'O total contado tem de bater com o recebido.')}
                </>
              )}

              {aba === 'financeiro' && (
                <Stack gap={3} data-contract="regua-cobranca">
                  {liga('emp-regua-ativo', 'Enviar lembrete de cobrança', reguaAtiva, (v) => mudaRegua('ativo', v ? '1' : '0'),
                    'E-mail ao cliente antes de o título vencer e depois, se não for pago.')}
                  <Grid cols={2} gap={3}>
                    {rotulado('emp-regua-dias', 'Dias após o vencimento', (
                      <Input id="emp-regua-dias" inputMode="numeric" value={reguaDias} disabled={!reguaAtiva}
                        onChange={(e) => mudaRegua('dias', e.target.value)} />
                    ), 'Separados por vírgula. Na última etapa o vendedor recebe uma tarefa para cobrar.')}
                    {rotulado('emp-regua-dias-antes', 'Dias antes do vencimento', (
                      <Input id="emp-regua-dias-antes" inputMode="numeric" value={reguaDiasAntes} disabled={!reguaAtiva}
                        placeholder="ex.: 3" onChange={(e) => mudaRegua('dias_antes', e.target.value)} />
                    ), 'Vazio = não avisa antes. Ex.: 3 avisa três dias antes de vencer.')}
                  </Grid>
                  {liga('emp-regua-whatsapp', 'Também por WhatsApp', reguaWhatsapp, (v) => mudaRegua('whatsapp', v ? '1' : '0'),
                    'Sai pelo WhatsApp marcado "atende cobrança" em Atendimento › Canais; sem marca, pelo de saída padrão.')}
                  {liga('emp-regua-ao-emitir', 'Enviar a cobrança ao emitir', reguaAoEmitir, (v) => mudaRegua('ao_emitir', v ? '1' : '0'),
                    'Quando um boleto ou Pix é emitido, o cliente recebe valor, vencimento e como pagar. Pix Automático e cartão não, porque o débito é automático.')}
                  <p className="pf-nota">Cliente que recusou e-mail ou WhatsApp não recebe por ali; o lembrete fica registrado com o motivo em Contas a Receber.</p>
                </Stack>
              )}

              {aba === 'app_lojas' && (
                <Stack gap={2} data-contract="app-lojas">
                  {/* Desmarcado manda '0', como o hidden da Blade: há ajuste com padrão ligado. Sem a chave no corpo, vale o valor gravado (ou o padrão). */}
                  {app_lojas.map((a) => liga(`emp-pos-${a.chave}`, a.rotulo, a.chave in pos ? [true, 1, '1', 'true'].some((x) => x === pos[a.chave]) : a.valor,
                    (v) => mudaPos(a.chave, v ? '1' : '0'), a.ajuda))}
                </Stack>
              )}

              {aba === 'contato' && (
                <Grid cols={2} gap={3}>
                  {/* Ajuda de produção mantida: o protótipo diz "sem limite", mas o valor é só sugestão no cadastro (charter, Non-Goals). */}
                  {rotulado('emp-cs-default_credit_limit', 'Limite de crédito padrão (R$)', (
                    <Input id="emp-cs-default_credit_limit" className="mono" value={comum.default_credit_limit == null ? '' : String(comum.default_credit_limit)}
                      onChange={(e) => mudaComum('default_credit_limit', e.target.value)} />
                  ), 'Sugerido no cadastro de cliente novo. Em branco = sem sugestão.')}
                </Grid>
              )}
            </Stack>
          </Deferred>
        </section>
      </div>
      </div>

      {/* Protótipo: um botão no fim da página para o formulário inteiro (era o "Salvar" do cabeçalho). */}
      <div className="cfg-salvar">
        <div className="hrm-note-ds">
          <Alert>
            <Info />
            <AlertTitle>Uma tela, um botão</AlertTitle>
            <AlertDescription>
              <span>O formulário inteiro (todas as abas) salva de uma vez em <code>POST /business/update</code> — trocar de aba não perde o que você digitou.</span>
            </AlertDescription>
          </Alert>
        </div>
        <Button data-contract="salvar" disabled={!sujo || salvando} onClick={salvar}>{salvando ? 'Salvando…' : 'Atualizar configurações'}</Button>
      </div>
    </div>
  );
}

EmpresaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default EmpresaIndex;
