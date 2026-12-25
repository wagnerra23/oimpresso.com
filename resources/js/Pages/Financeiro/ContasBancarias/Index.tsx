// @memcofre tela=/financeiro/contas-bancarias module=Financeiro
//
// Tela única de contas (decisão [W] 2026-10-27, opção A): cadastro, saldo e dados de boleto de cada conta.
// Fonte de forma: prototipo-ui/cowork/Wagner/financeiro-contas-bancarias-page.jsx.
// O saldo chega formatado do servidor (`saldo_texto`, mesmo SQL e mesmo num_f do núcleo): a tela não soma
// nem formata valor — total e KPIs ficam para decisão [W].
//
// `accounts` e `tipos_conta` chegam por Inertia::defer: undefined no 1º render, com esqueleto na tabela.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { MoreVertical, Settings } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Skeleton } from '@/Components/ui/skeleton';
import { Segmented } from '@/Components/ui/segmented';
import {
  DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { ConfigurarBoletoSheet } from './components/ConfigurarBoletoSheet';
import { ContaSheet, type ContaCadastro, type TipoConta } from './components/ContaSheet';
import { focoAoFechar, nomeBanco } from './_lib/bancos';
import AcoesDaTela from '@/Pages/Financeiro/_shared/AcoesDaTela';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import type { PageHeaderOverflowItem } from '@/Components/shared/PageHeaderTabs';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import { Inline } from '@/Components/layout';
import { naoEmiteBoleto } from './_lib/tipo-conta';

const ACOES_DA_TELA: PageHeaderOverflowItem[] = [
  { key: 'gateways', label: 'Gateways', icon: <Settings size={13} />, onClick: () => { window.location.href = '/settings/payment-gateways'; }, title: 'Credenciais API gateways de pagamento' },
];

interface Account extends ContaCadastro {
  account_number: string;
  complemento_id: number | null;
  banco_codigo: string | null;
  agencia: string | null;
  agencia_dv: string | null;
  conta_dv: string | null;
  carteira: string | null;
  convenio: string | null;
  codigo_cedente: string | null;
  beneficiario_documento: string | null;
  beneficiario_razao_social: string | null;
  beneficiario_logradouro: string | null;
  beneficiario_bairro: string | null;
  beneficiario_cidade: string | null;
  beneficiario_uf: string | null;
  beneficiario_cep: string | null;
  ativo_para_boleto: boolean | null;
  tipo_conta: string | null;
  metadata: Record<string, unknown> | null;
  tipo: string | null;
  subtipo: string | null;
  saldo_texto: string;
  encerrada: boolean;
  /** Há credencial ativa em Gateways de pagamento ligada a esta conta — é dela que a emissão lê. */
  gateway_configurado?: boolean;
}

interface Props {
  /** Inertia::defer — undefined até a lista chegar. */
  accounts?: Account[];
  bancos_suportados: string[];
  situacao: 'ativa' | 'encerrada';
  /** Inertia::defer — undefined até chegar. */
  tipos_conta?: TipoConta[];
}

/**
 * Situação do boleto da conta, com o Badge do DS (cor + texto, nunca só cor).
 * "Ativo" só quando o boleto sai de verdade: a emissão lê a credencial de Gateways de pagamento
 * (CnabBoletoAdapter), não os dados desta tela — sem credencial ligada, o badge avisa.
 */
function StatusBoleto({ account }: { account: Account }) {
  if (naoEmiteBoleto(account)) {
    return <span className="text-muted-foreground">Não emite boleto</span>;
  }
  if (!account.complemento_id) {
    return <Badge variant="warning" dot>Faltam dados</Badge>;
  }
  if (!account.ativo_para_boleto) {
    return <Badge variant="outline" dot>Boleto desligado</Badge>;
  }
  if (!account.gateway_configurado) {
    return <Badge variant="warning" dot>Falta configurar em Gateways</Badge>;
  }
  return <Badge variant="success" dot>Ativo{account.carteira ? ` · Carteira ${account.carteira}` : ''}</Badge>;
}

function agenciaConta(a: Account): string {
  if (a.agencia) {
    return `Ag. ${a.agencia}${a.agencia_dv ? '-' + a.agencia_dv : ''} · Conta ${a.account_number}${a.conta_dv ? '-' + a.conta_dv : ''}`;
  }
  return a.account_number || 'Sem número';
}

const idMenu = (id: number) => `contas-acoes-${id}`;
const idNome = (id: number) => `contas-nome-${id}`;

function LinhasEsqueleto() {
  return (
    <tbody aria-hidden="true">
      {Array.from({ length: 5 }).map((_, i) => (
        <tr key={i} className="border-t">
          <td className="px-3 py-3"><Skeleton className="h-4 w-28 md:w-40" /><Skeleton className="mt-1.5 h-3 w-20 md:w-28" /></td>
          <td className="px-3 py-3 hidden md:table-cell"><Skeleton className="h-4 w-24" /></td>
          <td className="px-3 py-3 hidden md:table-cell"><Skeleton className="h-4 w-28" /></td>
          <td className="px-3 py-3 hidden md:table-cell"><Skeleton className="h-5 w-24 rounded-full" /></td>
          <td className="px-3 py-3"><Skeleton className="ml-auto h-4 w-20" /></td>
          <td className="px-3 py-3"><Skeleton className="ml-auto h-8 w-8" /></td>
        </tr>
      ))}
    </tbody>
  );
}

function Index({ accounts, bancos_suportados, situacao, tipos_conta }: Props) {
  const [boleto, setBoleto] = useState<Account | null>(null);
  // undefined = fechado · null = Nova conta · Account = Editar conta.
  const [cadastro, setCadastro] = useState<Account | null | undefined>(undefined);
  const [encerrar, setEncerrar] = useState<Account | null>(null);
  // Elemento que recebe o foco quando o painel/diálogo fecha (o botão que o abriu).
  const [retorno, setRetorno] = useState<string | null>(null);
  const [ocupadoId, setOcupadoId] = useState<number | null>(null);

  const trocarSituacao = (v: string) => {
    if (!v || v === situacao) return;
    router.get('/financeiro/contas-bancarias', v === 'encerrada' ? { situacao: 'encerrada' } : {}, { preserveState: true, preserveScroll: true });
  };

  const mudarSituacao = (a: Account, acao: 'encerrar' | 'reativar') => {
    setOcupadoId(a.id);
    router.post(`/financeiro/contas-bancarias/${a.id}/${acao}`, {}, {
      preserveScroll: true,
      onSuccess: () => toast.success(acao === 'encerrar'
        ? `"${a.name}" encerrada. Para voltar a usar, reative em "Encerrada".`
        : `"${a.name}" reativada.`),
      onError: () => toast.error(`Não foi possível ${acao === 'encerrar' ? 'encerrar' : 'reativar'} "${a.name}". Tente de novo.`),
      onFinish: () => { setEncerrar(null); setOcupadoId(null); },
    });
  };

  const abrirCadastro = (a: Account | null, origem: string | null) => { setRetorno(origem); setCadastro(a); };
  const abrirBoleto = (a: Account) => { setRetorno(idMenu(a.id)); setBoleto(a); };

  const nomeSituacao = situacao === 'encerrada' ? 'encerrada' : 'ativa';
  const contagem = accounts === undefined
    ? 'Carregando contas…'
    : `${accounts.length} ${accounts.length === 1 ? `conta ${nomeSituacao}` : `contas ${nomeSituacao}s`}`;

  return (
    <>
      <div className="p-6 max-w-6xl mx-auto space-y-4">
        <PageHeader
          title="Contas bancárias"
          subtitle={
            <>
              Cadastro, saldo e boleto de cada conta. O boleto só sai depois que o banco da conta é
              configurado em{' '}
              <a href="/settings/payment-gateways" className="underline underline-offset-2">Gateways de pagamento</a>.
            </>
          }
          below={<FinanceiroAbas active="contas-bancarias" extraOverflowItems={ACOES_DA_TELA} />}
        >
          <Inline id="contas-nova" gap={2} className="flex-shrink-0 ml-auto">
            <AcoesDaTela itens={ACOES_DA_TELA} />
            <PageHeaderPrimary label="Nova conta" onClick={() => abrirCadastro(null, 'contas-nova')} />
          </Inline>
        </PageHeader>

        <div className="rounded-md border bg-card">
          <Inline wrap gap={3} className="px-3 py-2.5 border-b">
            <Segmented
              aria-label="Situação da conta"
              value={situacao}
              onValueChange={trocarSituacao}
              options={[{ value: 'ativa', label: 'Ativa' }, { value: 'encerrada', label: 'Encerrada' }]}
            />
            <span className="ml-auto text-sm text-muted-foreground" aria-live="polite">{contagem}</span>
          </Inline>

          {/* relative: o texto sr-only (absoluto) fica preso aqui e não alarga a página a 375px (medido). */}
          <div className="relative overflow-x-auto">
            <table className="w-full text-sm" aria-busy={accounts === undefined || undefined}>
              <caption className="sr-only">
                {situacao === 'encerrada' ? 'Contas encerradas' : 'Contas ativas'}: nome, tipo, banco, situação do boleto e saldo
              </caption>
              <thead className="bg-muted/50">
                <tr className="text-left text-xs text-muted-foreground">
                  <th scope="col" className="px-3 py-2 font-medium">Conta</th>
                  <th scope="col" className="px-3 py-2 font-medium hidden md:table-cell">Tipo · subtipo</th>
                  <th scope="col" className="px-3 py-2 font-medium hidden md:table-cell">Banco</th>
                  <th scope="col" className="px-3 py-2 font-medium hidden md:table-cell">Boleto</th>
                  <th scope="col" className="px-3 py-2 font-medium text-right">Saldo</th>
                  <th scope="col" className="px-3 py-2"><span className="sr-only">Ações</span></th>
                </tr>
              </thead>
              <Deferred data="accounts" fallback={<LinhasEsqueleto />}>
                <tbody>
                  {accounts?.length === 0 && (
                    <tr>
                      <td colSpan={6} className="px-3 py-10 text-center text-muted-foreground">
                        {situacao === 'encerrada' ? (
                          <>
                            <p className="m-0">Nenhuma conta encerrada.</p>
                            <p className="text-xs mt-1 mb-3">Conta encerrada sai da lista de ativas, mas guarda os lançamentos e o saldo.</p>
                            <Button size="sm" variant="outline" onClick={() => trocarSituacao('ativa')}>Ver contas ativas</Button>
                          </>
                        ) : (
                          <>
                            <p className="m-0">Nenhuma conta ativa ainda.</p>
                            <p className="text-xs mt-1 mb-3">Cadastre a conta do banco ou o caixa da loja para receber, pagar e emitir boleto.</p>
                            <Button id="contas-primeira" size="sm" onClick={() => abrirCadastro(null, 'contas-primeira')}>Cadastrar a primeira conta</Button>
                          </>
                        )}
                      </td>
                    </tr>
                  )}
                  {accounts?.map((a) => (
                    <tr key={a.id} className="border-t hover:bg-muted/30">
                      <td className="px-3 py-2.5">
                        <button
                          type="button"
                          id={idNome(a.id)}
                          className="min-h-6 font-medium text-left hover:underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-sm"
                          onClick={() => abrirCadastro(a, idNome(a.id))}
                          aria-label={`Editar a conta ${a.name}`}
                        >
                          {a.name}
                        </button>
                        <div className="text-xs text-muted-foreground font-mono">{agenciaConta(a)}</div>
                        {/* Abaixo de 768px Tipo, Banco e Boleto saem das colunas (saldo e ações ficam à vista) e vêm para cá. */}
                        {a.banco_codigo && <div className="md:hidden text-xs text-muted-foreground">{nomeBanco(a.banco_codigo)}</div>}
                        <div className="md:hidden mt-1"><StatusBoleto account={a} /></div>
                      </td>
                      <td className="px-3 py-2.5 hidden md:table-cell">{a.tipo ? (a.subtipo ? `${a.tipo} · ${a.subtipo}` : a.tipo) : <span className="text-muted-foreground">Sem tipo</span>}</td>
                      <td className="px-3 py-2.5 hidden md:table-cell">{a.banco_codigo ? nomeBanco(a.banco_codigo) : <span className="text-muted-foreground">Sem banco</span>}</td>
                      <td className="px-3 py-2.5 hidden md:table-cell"><StatusBoleto account={a} /></td>
                      <td className="px-3 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">{a.saldo_texto}</td>
                      <td className="px-3 py-2.5 text-right">
                        <DropdownMenu>
                          <DropdownMenuTrigger asChild>
                            <Button id={idMenu(a.id)} variant="ghost" size="icon" aria-label={`Ações da conta ${a.name}`} disabled={ocupadoId === a.id}>
                              <MoreVertical className="h-4 w-4" aria-hidden="true" />
                            </Button>
                          </DropdownMenuTrigger>
                          <DropdownMenuContent align="end">
                            <DropdownMenuItem onSelect={() => abrirCadastro(a, idMenu(a.id))}>Editar conta</DropdownMenuItem>
                            <DropdownMenuItem onSelect={() => abrirBoleto(a)}>{a.complemento_id ? 'Editar boleto' : 'Configurar boleto'}</DropdownMenuItem>
                            <DropdownMenuSeparator />
                            {a.encerrada ? (
                              <DropdownMenuItem onSelect={() => mudarSituacao(a, 'reativar')}>Reativar conta</DropdownMenuItem>
                            ) : (
                              <DropdownMenuItem className="text-destructive" onSelect={() => { setRetorno(idMenu(a.id)); setEncerrar(a); }}>Encerrar conta</DropdownMenuItem>
                            )}
                          </DropdownMenuContent>
                        </DropdownMenu>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </Deferred>
            </table>
          </div>
          <p className="text-xs text-muted-foreground px-3 py-2.5 border-t m-0">
            O saldo vem do mesmo cálculo das contas de pagamento (crédito − débito).{' '}
            {bancos_suportados.length} bancos emitem boleto; a lista aparece em "Configurar boleto".
          </p>
        </div>
      </div>

      {boleto && (
        <ConfigurarBoletoSheet account={boleto} bancosSuportados={bancos_suportados} retornoFoco={retorno} onClose={() => setBoleto(null)} />
      )}

      {cadastro !== undefined && (
        <ContaSheet conta={cadastro} tipos={tipos_conta ?? []} retornoFoco={retorno} retornoReserva="contas-nova" onClose={() => setCadastro(undefined)} />
      )}

      <AlertDialog open={encerrar !== null} onOpenChange={(o) => { if (!o) setEncerrar(null); }}>
        <AlertDialogContent onCloseAutoFocus={focoAoFechar(retorno)}>
          <AlertDialogHeader>
            <AlertDialogTitle>Encerrar a conta {encerrar?.name}?</AlertDialogTitle>
            <AlertDialogDescription>
              A conta sai da lista de ativas. Os lançamentos e o saldo ficam como estão; dá para reativar depois em "Encerrada".
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={() => encerrar && mudarSituacao(encerrar, 'encerrar')}>Encerrar conta</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}

Index.layout = (page: React.ReactNode) => (
  <AppShellV2 title="Contas bancárias" breadcrumbItems={[{ label: 'Financeiro' }, { label: 'Contas bancárias' }]}>
    {page}
  </AppShellV2>
);
export default Index;
