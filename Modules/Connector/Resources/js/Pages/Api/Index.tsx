// @memcofre
//   tela: /connector/client
//   module: Connector
//   stories: US-CONN-001 · US-CONN-013 · thread Connector/04 (CONN-O3 · Blade → Inertia)
//   permissao: superadmin
//
// Credenciais OAuth (password grant) dos apps externos do negócio — WR Comercial, app do técnico.
// Charter: ./Index.charter.md · Casos: ./Index.casos.md · Contrato: governance/design/contracts/connector-api.contract.json
// Âncora de design: prototipo-ui/cowork/Wagner/connector-page.jsx → ClientsView()
//
// PR-a entregou a aba de clients (lista, criar, excluir); o PR-b, as abas Documentação, Saúde e
// Módulo (`_components/ConnectorAbas.tsx`). A aba vem de `?aba=` — é o que o menu usa para abrir
// a Documentação direto. O segredo nunca vem na lista ([W] D6): só no flash da criação,
// mostrado uma vez num bloco copiável que fica até o usuário fechar.

import AppShellV2 from '@/Layouts/AppShellV2';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Copy, MoreHorizontal, Search } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { PageHeader } from '@/Components/PageHeader';
import SuperadminTabs from '@/Components/shared/SuperadminTabs';
import EmptyState from '@/Components/shared/EmptyState';
import { toast } from 'sonner';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { DocsAba, ModuloAba, SaudeAba, type Endpoint, type Execucao, type Modulo } from './_components/ConnectorAbas';
import { WebhooksAba, type Webhooks, type EventoDeAviso, type SegredoDoDestino } from './_components/WebhooksAba';
import { QuemUsaDrawer } from './_components/QuemUsa';
import { RegrasDaCredencial } from './_components/RegrasDaCredencial';
import { resumoDasRegras, type Area, type RegrasDoClient } from './_components/regrasTexto';
import { nomesQuePerdem, type TokenUso } from './_components/quemUsaTexto';
import { MOLDURA, TABELA } from './_components/tabela';

interface Client {
  id: number; name: string; user_name: string; created_at: string | null; active_tokens_24h: number;
  tokens: TokenUso[]; tokens_resto: number; regras: RegrasDoClient | null;
  uso?: { chamadas: number; erros: number; ultimo_erro: string | null } | null;
}
interface Credencial { id: number; name: string; secret: string }
interface Props {
  clients: Client[]; is_demo: boolean; endpoints_count: number; credencial: Credencial | null;
  areas: Area[]; endpoints: Endpoint[]; modulo: Modulo; saude: Execucao[];
  webhooks: Webhooks; webhook_eventos: EventoDeAviso[]; webhook_segredo: SegredoDoDestino | null; empresa: { id: number; nome: string };
}

const ABAS = [
  { key: 'clients', label: 'API clients', titulo: 'Conector — API clients' },
  { key: 'webhooks', label: 'Webhooks', titulo: 'Conector — webhooks' },
  { key: 'docs', label: 'Documentação', titulo: 'Conector — documentação da API' },
  { key: 'saude', label: 'Saúde', titulo: 'Conector — saúde' },
  { key: 'modulo', label: 'Módulo', titulo: 'Conector — módulo' },
] as const;
type Aba = (typeof ABAS)[number]['key'];
const abaDaUrl = (): Aba => {
  const a = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('aba');
  return ABAS.some((x) => x.key === a) ? (a as Aba) : 'clients';
};

const MSG_OBRIGATORIO = 'O nome do client OAuth é obrigatório.';
const MSG_TETO = 'O nome do client não pode ultrapassar 191 caracteres.';
const dataCurta = (iso: string | null) => (iso ? new Date(`${iso}T00:00:00`).toLocaleDateString('pt-BR') : '—');
// Só diz que copiou quando o navegador confirmou.
const copiar = async (txt: string, feito: string) => {
  try { await navigator.clipboard.writeText(txt); toast.success(feito); }
  catch { toast.error('Não foi possível copiar. Selecione o valor na tela e use Ctrl+C.'); }
};

function ApiIndex({ clients, is_demo, endpoints_count, credencial, areas, endpoints, modulo, saude, webhooks, webhook_eventos, webhook_segredo, empresa }: Props) {
  const [aba, setAba] = useState<Aba>(abaDaUrl);
  const trocarAba = (k: string) => {
    setAba(k as Aba);
    try { window.history.replaceState(window.history.state, '', k === 'clients' ? window.location.pathname : `?aba=${k}`); } catch { /* sem history: a aba troca igual */ }
  };
  const [q, setQ] = useState('');
  const [novo, setNovo] = useState(false);
  const [excluir, setExcluir] = useState<Client | null>(null);
  const [naoExcluiu, setNaoExcluiu] = useState<Client | null>(null);
  const [trocar, setTrocar] = useState<Client | null>(null);
  const [regras, setRegras] = useState<Client | null>(null);
  const [quemUsa, setQuemUsa] = useState<Client | null>(null);
  const [criada, setCriada] = useState<Credencial | null>(credencial);
  const busca = useRef<HTMLInputElement>(null);
  useEffect(() => setCriada(credencial), [credencial]);
  // Fica até a pessoa fechar, mesmo trocando de aba ou desativando outro destino. Sai da página guardada
  // no navegador na hora: voltar pelo histórico não mostra o segredo de novo.
  const [segredo, setSegredo] = useState<SegredoDoDestino | null>(webhook_segredo);
  useEffect(() => {
    if (webhook_segredo) { setSegredo(webhook_segredo); router.replaceProp('webhook_segredo', null); }
  }, [webhook_segredo]);

  useEffect(() => {
    const k = (e: KeyboardEvent) => {
      if (e.ctrlKey || e.metaKey || e.altKey || /^(INPUT|TEXTAREA)$/.test((e.target as HTMLElement).tagName)) return;
      if (document.querySelector('[role="dialog"], [role="alertdialog"]')) return; // não abre por cima de outra janela
      if (e.key === '/') { e.preventDefault(); busca.current?.focus(); }
      if (e.key === 'n' && !is_demo && aba === 'clients') { e.preventDefault(); setNovo(true); }
    };
    document.addEventListener('keydown', k);
    return () => document.removeEventListener('keydown', k);
  }, [is_demo, aba]);

  const termo = q.trim().toLowerCase();
  const lista = useMemo(() => clients.filter((c) => !termo || `${c.name} ${c.id}`.toLowerCase().includes(termo)), [clients, termo]);
  // A lista é do negócio; saúde e instalação valem para a plataforma; a documentação não tem escopo.
  const escopo = { clients: 'superadmin · este negócio', webhooks: `superadmin · ${empresa.nome}`, docs: 'superadmin', saude: 'superadmin · todos os negócios', modulo: 'superadmin · todos os negócios' }[aba];
  const tokens = clients.reduce((n, c) => n + c.active_tokens_24h, 0);

  return (
    <div className="pb-8">
      <div data-contract="page-header">
        <PageHeader below={<SuperadminTabs />} title={ABAS.find((x) => x.key === aba)?.titulo ?? 'Conector — API clients'} subtitle={<>{endpoints_count} endpoints · OAuth do Passport · 120 req/min por token</>}
          actions={<span className="text-xs text-muted-foreground">{escopo}</span>} />
      </div>
      <div data-contract="tabs" className="px-6 pt-2">
        <PageHeaderTabs group="sistema" activeGhostKey={aba} onGhostChange={trocarAba}
          ghosts={ABAS.map((x) => ({ key: x.key, label: x.label, href: x.key === 'clients' ? '/connector/client' : `/connector/client?aba=${x.key}` }))} />
      </div>
      {aba === 'webhooks' && <div className="px-6 pt-4"><WebhooksAba dados={webhooks} eventos={webhook_eventos} empresa={empresa} demo={is_demo} segredo={segredo} onFecharSegredo={() => setSegredo(null)} /></div>}
      {aba === 'docs' && <div className="px-6 pt-4"><DocsAba endpoints={endpoints} /></div>}
      {aba === 'saude' && <div className="px-6 pt-4"><SaudeAba historico={saude ?? []} /></div>}
      {aba === 'modulo' && <div className="px-6 pt-4"><ModuloAba modulo={modulo} rotas={endpoints_count} /></div>}
      {aba === 'clients' && <div className="flex flex-col gap-4 px-6 pt-4">
        {is_demo ? (
          <div data-contract="aviso-demo" className="rounded-md border border-warning/30 bg-warning/5 p-3 text-sm">
            <b>Desligado na demonstração</b> — nenhuma credencial é listada e nada pode ser emitido nesta base.
          </div>
        ) : (
          <div data-contract="aviso-permissao" className="rounded-md border border-info/30 bg-info/5 p-3 text-sm">
            <b>Só superadmin emite credencial de API</b> — emitir e revogar acesso de app externo não se delega.
          </div>
        )}

        <KpiGrid cols={4} data-contract="kpis">
          <KpiCard label="Clients ativos" value={clients.length} description="somente deste negócio" />
          <KpiCard label="Tokens ativos em 24 h" value={tokens} description="emitidos pelo Passport" />
          <KpiCard label="Endpoints publicados" value={endpoints_count} description="prefixo connector/api" />
          <KpiCard label="Limite por token" value="120 req/min" description="throttle da API externa" />
        </KpiGrid>

        <div data-contract="toolbar" className="flex flex-wrap items-center gap-2">
          <div className="relative min-w-64 flex-1">
            <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input ref={busca} className="cw-input-icon-left" value={q} onChange={(e) => setQ(e.target.value)}
              placeholder="Buscar client por nome ou id…" aria-label="Buscar client" />
          </div>
          <span className="text-xs text-muted-foreground"><kbd className="rounded border border-border px-1.5 py-0.5">n</kbd> novo client · <kbd className="rounded border border-border px-1.5 py-0.5">/</kbd> buscar</span>
          <Button disabled={is_demo} onClick={() => setNovo(true)}>Criar API client</Button>
        </div>

        {criada && (
          <div data-contract="credencial-criada" className="rounded-md border border-warning/40 bg-warning/5 p-4 text-sm">
            <div className="flex items-center justify-between"><b>Client “{criada.name}” criado</b>
              <Button variant="ghost" size="sm" onClick={() => setCriada(null)}>Fechar</Button></div>
            {([['client_id', String(criada.id)], ['client_secret', criada.secret]] as const).map(([rotulo, valor]) => (
              <div key={rotulo} className="mt-2 flex items-center gap-2">
                <span className="w-28 text-xs text-muted-foreground">{rotulo}</span>
                <code className="select-all break-all font-mono">{valor}</code>
                <Button variant="ghost" size="sm" aria-label={`Copiar ${rotulo}`} onClick={() => copiar(valor, rotulo === 'client_id' ? 'client_id copiado.' : 'Segredo copiado.')}><Copy className="size-3.5" /></Button>
              </div>
            ))}
            <p className="mt-2 text-warning-fg">Esta é a única vez que o segredo aparece. Copie e guarde no app: nenhuma tela mostra esse valor de novo — nem para o administrador. Perdeu, emite outra e exclui esta.</p>
          </div>
        )}

        {naoExcluiu && (
          <div role="alert" data-contract="falha-excluir" className="rounded-md border border-destructive/40 bg-destructive/5 p-4 text-sm">
            <b>“{naoExcluiu.name}” não foi excluído</b>
            <p className="mt-1">O servidor não confirmou a exclusão. O client continua na lista e quem usa esta credencial segue com acesso.</p>
            <div className="mt-3 flex gap-2">
              <Button variant="outline" size="sm" onClick={() => { setExcluir(naoExcluiu); setNaoExcluiu(null); }}>Tentar de novo</Button>
              <Button variant="ghost" size="sm" onClick={() => setNaoExcluiu(null)}>Fechar</Button>
            </div>
          </div>
        )}

        {lista.length > 0 ? (
          <div className={MOLDURA}><table data-contract="clients-table" className={TABELA}>
            <thead><tr>
              <th>ID</th><th>Nome</th><th>Segredo</th><th>Tokens 24 h</th><th>Criado</th><th><span className="sr-only">Ações</span></th>
            </tr></thead>
            <tbody>
              {lista.map((c) => (
                <tr key={c.id}>
                  <td className="font-mono">{c.id}</td>
                  <td><div className="text-[12.5px] font-medium">{c.name}</div><div className="font-mono text-[11px] text-muted-foreground">por {c.user_name} · redirecionamento http://localhost</div>{c.regras ? <div className="text-xs text-muted-foreground">{resumoDasRegras(c.regras, areas)}</div> : null}{c.uso ? <div className="text-xs text-muted-foreground">{c.uso.chamadas.toLocaleString('pt-BR')} chamadas em 30 dias, {c.uso.erros ? `${c.uso.erros.toLocaleString('pt-BR')} com erro (último: ${c.uso.ultimo_erro})` : 'nenhuma com erro'}</div> : null}</td>
                  <td><span className="font-mono text-[11.5px] text-muted-foreground">•••• guardado</span> <span className="inline-block whitespace-nowrap rounded-full border px-2 py-px text-[10.5px] text-muted-foreground">não é exibível</span></td>
                  <td className="tabular-nums">{c.active_tokens_24h > 0 ? c.active_tokens_24h : '—'}</td>
                  <td className="tabular-nums">{dataCurta(c.created_at)}</td>
                  <td className="text-right">
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild><Button variant="ghost" size="sm" className="text-muted-foreground" aria-label={`Ações do client ${c.name}`}><MoreHorizontal className="size-4" /></Button></DropdownMenuTrigger>
                      <DropdownMenuContent align="end">
                        <DropdownMenuItem onSelect={() => setQuemUsa(c)}>Ver quem usa</DropdownMenuItem>
                        <DropdownMenuItem onSelect={() => copiar(String(c.id), 'client_id copiado.')}>Copiar o ID do client</DropdownMenuItem>
                        <DropdownMenuItem onSelect={() => setRegras(c)}>O que ela pode</DropdownMenuItem>
                        <DropdownMenuItem onSelect={() => setTrocar(c)}>Trocar sem parar</DropdownMenuItem>
                        <DropdownMenuItem onSelect={() => setNovo(true)}>Emitir credencial nova</DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem className="text-destructive" onSelect={() => setExcluir(c)}>Excluir client</DropdownMenuItem>
                      </DropdownMenuContent>
                    </DropdownMenu>
                  </td>
                </tr>
              ))}
            </tbody>
          </table></div>
        ) : (
          <div data-contract="vazio">
            {is_demo ? (
              <EmptyState title="Credenciais desligadas na demonstração" description="Nesta base pública nenhuma credencial de API é listada nem emitida." />
            ) : clients.length === 0 ? (
              <EmptyState title="Nenhuma credencial emitida ainda"
                description="Um API client é a credencial que um programa de fora usa pra entrar aqui — o WR Comercial no balcão, o aplicativo do técnico. Cada um recebe o seu, pra você poder cortar um sem derrubar os outros."
                action={<Button onClick={() => setNovo(true)}>Criar o primeiro API client</Button>} />
            ) : (
              <EmptyState variant="search" title={`Nenhum client casa com “${q}”`} description="A busca cobre nome e id."
                action={<Button variant="outline" onClick={() => setQ('')}>Limpar busca</Button>} />
            )}
          </div>
        )}
      </div>}

      <QuemUsaDrawer client={quemUsa} onClose={() => setQuemUsa(null)} />

      {regras ? <RegrasDaCredencial key={regras.id} client={regras} areas={areas} onClose={() => setRegras(null)} /> : null}

      <NovoClient open={novo} onClose={() => setNovo(false)} nomes={clients.map((c) => c.name)} />

      <AlertDialog open={!!trocar} onOpenChange={(v) => !v && setTrocar(null)}>
        <AlertDialogContent data-contract="confirm-trocar">
          <AlertDialogHeader><AlertDialogTitle>Criar uma credencial nova com as mesmas regras?</AlertDialogTitle></AlertDialogHeader>
          <p className="text-sm">A atual (<b>{trocar?.name}</b>) continua valendo por 7 dias, para você trocar no programa sem parar a integração.</p>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={() => trocar && router.post(`/connector/client/${trocar.id}/trocar`, { dias: 7 }, { preserveScroll: true })}>Criar credencial nova</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <AlertDialog open={!!excluir} onOpenChange={(v) => !v && setExcluir(null)}>
        <AlertDialogContent data-contract="confirm-excluir">
          <AlertDialogHeader><AlertDialogTitle>Excluir este API client?</AlertDialogTitle></AlertDialogHeader>
          <p className="text-sm">O client <b>{excluir?.name}</b> sai da lista e ninguém mais consegue pedir token novo com ele.</p>
          <p data-contract="confirm-quem-perde" className="text-sm text-warning-fg">{excluir && excluir.tokens.length > 0
            ? `Perdem o acesso na hora: ${nomesQuePerdem(excluir.tokens, excluir.tokens_resto)}. A exclusão revoga os tokens junto.`
            : 'Ninguém deste negócio tem acesso aberto com esta credencial — os tokens que existirem são revogados junto.'}</p>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction className="bg-destructive text-white hover:bg-destructive/90"
              onClick={() => excluir && router.delete(`/connector/client/${excluir.id}`, {
                preserveScroll: true, preserveState: true,
                onSuccess: (p) => setNaoExcluiu((p.props.flash as { error?: unknown } | undefined)?.error ? excluir : null),
              })}>Excluir client</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}

// StoreOauthClientRequest: name obrigatório, até 191. As mensagens são as do servidor.
function NovoClient({ open, onClose, nomes }: { open: boolean; onClose: () => void; nomes: string[] }) {
  const form = useForm({ name: '' });
  const [tentou, setTentou] = useState(false);
  useEffect(() => { if (open) { form.reset(); form.clearErrors(); setTentou(false); } }, [open]); // eslint-disable-line react-hooks/exhaustive-deps
  const limpo = form.data.name.trim();
  const erro = limpo.length === 0 ? MSG_OBRIGATORIO : limpo.length > 191 ? MSG_TETO : null;
  const dup = !erro && nomes.some((n) => n.toLowerCase() === limpo.toLowerCase());
  const salvar = () => {
    if (erro) { setTentou(true); return; }
    form.post('/connector/client', { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Dialog open={open} onOpenChange={(v) => !v && onClose()}>
      <DialogContent>
        <DialogHeader><DialogTitle>Criar API client</DialogTitle></DialogHeader>
        <div data-contract="novo-client-form" className="flex flex-col gap-2 text-sm">
          <label htmlFor="cnx-nome" className="font-medium">Nome</label>
          <Input id="cnx-nome" autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)}
            placeholder="Onde essa credencial vai rodar" aria-invalid={tentou && !!erro ? true : undefined} />
          {((tentou && erro) || form.errors.name) && <p className="text-xs text-destructive">{form.errors.name ?? erro}</p>}
          {dup && <p className="text-xs text-warning-fg">Já existe um client com esse nome. O sistema aceita duplicado — depois ninguém sabe qual revogar.</p>}
          <dl className="grid grid-cols-[8rem_1fr] gap-1 text-xs">
            <dt className="text-muted-foreground">Redirecionamento</dt><dd className="font-mono">http://localhost</dd>
            <dt className="text-muted-foreground">Tipo</dt><dd>client de senha (o app troca usuário e senha por token)</dd>
          </dl>
          <p className="text-xs text-muted-foreground">Ao salvar, o segredo aparece <b>uma única vez</b>: depois disso nenhuma tela mostra esse valor — nem para você. A credencial continua valendo no app.</p>
        </div>
        <DialogFooter>
          <Button variant="ghost" onClick={onClose}>Cancelar</Button>
          <Button onClick={salvar} disabled={form.processing}>Salvar</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

ApiIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default ApiIndex;
