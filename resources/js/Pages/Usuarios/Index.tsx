// @memcofre
//   tela: /users
//   module: User
//   stories: thread sistema/playbook/01
//   permissao: user.view ou user.create (ver) · user.create · user.update · user.delete
//
// Usuários: quem acessa o ERP do negócio. Mesma lista da DataTable da Blade (sem comissionados).
// Charter: ./Index.charter.md · Casos: ./Index.casos.md · RUNBOOK: memory/requisitos/User/RUNBOOK-usuarios.md
// Âncora de design: prototipo-ui/cowork/Wagner/usuarios-page.jsx → UsuariosPage()
//
// Thread sistema/playbook/11: as Blades manage_user/* saíram. Cadastrar, editar e a ficha
// (atividade, vendas/OS no nome, lojas) vivem no drawer; /users/create, /users/{id}/edit e
// /users/{id} redirecionam para cá com ?novo=1, ?editar=ID e ?usuario=ID.
// Do protótipo ficam fora (RUNBOOK §10): convite por e-mail, link de redefinição, último acesso e
// 2 etapas — o legado não tem a fonte (não há envio de convite nem registro de último acesso).

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router } from '@inertiajs/react';
import PessoasPorPlanilha from './_components/PessoasPorPlanilha';
import UsuarioForm from './_components/UsuarioForm';
import { pedirJson } from './_components/pedirJson';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { MoreHorizontal, Plus, Search } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Badge } from '@/Components/ui/badge';
import { Avatar, AvatarFallback } from '@/Components/ui/avatar';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/Components/ui/sheet';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { PageHeader } from '@/Components/PageHeader';
import EmptyState from '@/Components/shared/EmptyState';
import DataTable from '@/Components/shared/DataTable';
import KpiGrid from '@/Components/shared/KpiGrid';
import KpiCard from '@/Components/shared/KpiCard';
import type { ColumnDef } from '@tanstack/react-table';
import { Grid, Inline, Stack } from '@/Components/layout';

interface Usuario {
  id: number; usuario: string | null; nome: string; email: string | null;
  login: boolean; ativo: boolean; funcao: string | null; voce: boolean;
}
interface Pode { criar: boolean; ver: boolean; editar: boolean; excluir: boolean }
interface Abrir { novo: boolean; editar: number | null; usuario: number | null }
interface Props { usuarios?: Usuario[]; pode: Pode; abrir?: Abrir }
interface Ficha {
  desde: string | null; lojas: string; contato: string | null; comissao: number | null;
  vendas: number; os: number; atividade: Array<{ quando: string | null; acao: string; por: string | null }>;
}

const TODOS = 'todos';
const parar = (e: { stopPropagation: () => void }) => e.stopPropagation();
const iniciais = (u: Usuario) => u.nome.split(/\s+/).filter(Boolean).slice(-2).map((p) => p[0]).join('').toUpperCase() || '?';

function xsrf(): string {
  return decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/**
 * Mesmo pedido que o botão de excluir da Blade: verbo DELETE de verdade + AJAX (o destroy() só
 * responde a AJAX). POST com `_method=DELETE` cai em 405 nesta rota (medido no CT 100, 2026-10-07).
 */
async function excluirUsuario(id: number): Promise<{ success: boolean; msg?: string }> {
  const r = await fetch(`/users/${id}`, {
    method: 'DELETE',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() },
  });
  const corpo = await r.json().catch(() => null);
  if (corpo && typeof corpo.success === 'boolean') return corpo;
  return { success: false, msg: `Não foi possível excluir (HTTP ${r.status}).` };
}

function Situacao({ u }: { u: Usuario }) {
  return <Badge variant={u.ativo ? 'success' : 'neutral'} dot>{u.ativo ? 'Ativo' : 'Inativo'}</Badge>;
}

function UsuariosIndex({ usuarios: usuariosProp, pode, abrir }: Props) {
  const usuarios = useMemo(() => usuariosProp ?? [], [usuariosProp]);
  const [q, setQ] = useState('');
  const [fFuncao, setFFuncao] = useState(TODOS);
  const [fSituacao, setFSituacao] = useState(TODOS);
  const [detalhe, setDetalhe] = useState<Usuario | null>(null);
  const [excluir, setExcluir] = useState<Usuario | null>(null);
  const [confirmacao, setConfirmacao] = useState('');
  const [aviso, setAviso] = useState<string | null>(null);
  const [form, setForm] = useState<{ id?: number } | null>(null);
  const [ficha, setFicha] = useState<Ficha | null>(null);
  const [mudandoSituacao, setMudandoSituacao] = useState(false);
  const busca = useRef<HTMLInputElement>(null);

  // URLs antigas (/users/create, /users/{id}/edit, /users/{id}) chegam como ?novo, ?editar, ?usuario.
  useEffect(() => {
    if (abrir?.novo && pode.criar) setForm({});
    else if (abrir?.editar && pode.editar) setForm({ id: abrir.editar });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);
  useEffect(() => {
    if (!abrir?.usuario || !usuariosProp) return;
    const u = usuariosProp.find((x) => x.id === abrir.usuario);
    if (u) setDetalhe(u);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [usuariosProp]);

  useEffect(() => {
    setFicha(null);
    if (!detalhe || !pode.ver) return;
    let vivo = true;
    pedirJson<Ficha>(`/users/${detalhe.id}`).then((r) => { if (vivo && r.ok) setFicha(r.dados); });
    return () => { vivo = false; };
  }, [detalhe, pode.ver]);

  const abrirForm = (id?: number) => { setDetalhe(null); setForm(id ? { id } : {}); };
  const salvo = (msg: string) => { setForm(null); setAviso(msg); router.reload({ only: ['usuarios'] }); };
  const trocarSituacao = async (u: Usuario) => {
    setMudandoSituacao(true);
    const r = await pedirJson<{ success: boolean; msg?: string }>(`/users/${u.id}`, 'PUT', { is_active: u.ativo ? 'inactive' : 'active' });
    setMudandoSituacao(false);
    if (!r.dados?.success) { setAviso(r.dados?.msg || 'Não foi possível mudar a situação.'); return; }
    setDetalhe((d) => (d && d.id === u.id ? { ...d, ativo: !u.ativo } : d));
    setAviso(u.ativo ? `Usuário desativado: ${u.nome}.` : `Usuário ativado: ${u.nome}.`);
    router.reload({ only: ['usuarios'] });
  };

  useEffect(() => {
    const k = (e: KeyboardEvent) => {
      if (/^(INPUT|TEXTAREA|SELECT)$/.test((e.target as HTMLElement).tagName)) return;
      if (e.key === '/') { e.preventDefault(); busca.current?.focus(); }
      if (e.key === 'n' && pode.criar) { e.preventDefault(); abrirForm(); }
    };
    document.addEventListener('keydown', k);
    return () => document.removeEventListener('keydown', k);
  }, [pode.criar]);

  const funcoes = useMemo(() => {
    const m = new Map<string, number>();
    usuarios.forEach((u) => { if (u.funcao) m.set(u.funcao, (m.get(u.funcao) ?? 0) + 1); });
    return [...m.entries()].sort(([a], [b]) => a.localeCompare(b, 'pt-BR'));
  }, [usuarios]);
  const ativos = usuarios.filter((u) => u.ativo).length;

  const termo = q.trim().toLowerCase();
  const lista = useMemo(() => usuarios.filter((u) => {
    if (fFuncao !== TODOS && u.funcao !== fFuncao) return false;
    if (fSituacao !== TODOS && (fSituacao === 'ativo') !== u.ativo) return false;
    return !termo || [u.nome, u.usuario, u.email, u.funcao].some((v) => (v ?? '').toLowerCase().includes(termo));
  }), [usuarios, fFuncao, fSituacao, termo]);
  const filtrando = fFuncao !== TODOS || fSituacao !== TODOS;

  const podeExcluir = (u: Usuario) => pode.excluir && !u.voce;
  const abrirExcluir = (u: Usuario) => { setDetalhe(null); setConfirmacao(''); setExcluir(u); };
  // Quem tem login confirma digitando o usuário (protótipo, D5 [W] 2026-08-19).
  const liberaExclusao = !!excluir && (!excluir.usuario || confirmacao.trim() === excluir.usuario);
  const confirmarExclusao = async () => {
    if (!excluir || !liberaExclusao) return;
    const r = await excluirUsuario(excluir.id);
    setExcluir(null);
    setAviso(r.msg ?? null);
    if (r.success) router.reload({ only: ['usuarios'] });
  };

  const [planilha, setPlanilha] = useState(false);
  const [convite, setConvite] = useState<{ nome: string; link: string; dias: number } | null>(null);
  const gerarLink = async (u: Usuario) => {
    const r = await pedirJson<{ success: boolean; msg?: string; message?: string; link?: string; dias?: number }>(`/users/${u.id}/convite`, 'POST');
    if (r.dados?.link) setConvite({ nome: u.nome, link: r.dados.link, dias: r.dados.dias ?? 7 });
    else setAviso(r.dados?.msg ?? r.dados?.message ?? 'Não foi possível gerar o link.');
  };

  const enviarConvite = async (u: Usuario) => {
    const r = await pedirJson<{ success: boolean; msg?: string; message?: string }>(`/users/${u.id}/convite`, 'POST', { enviar: true });
    setAviso(r.dados?.msg ?? r.dados?.message ?? 'Não foi possível enviar o convite.');
  };

  const colunas: ColumnDef<Usuario, unknown>[] = [
    {
      id: 'usuario', header: 'Usuário',
      cell: ({ row: { original: u } }) => (
        <Inline gap={3}>
          <Avatar aria-hidden className="size-8"><AvatarFallback className="text-xs font-semibold">{iniciais(u)}</AvatarFallback></Avatar>
          <Stack gap={0}>
            <span className="font-medium">{u.nome || '—'}{u.voce && <Badge variant="outline" className="ml-2">você</Badge>}</span>
            <span className="text-xs text-muted-foreground">{u.usuario ? `@${u.usuario}` : 'sem login'}</span>
          </Stack>
        </Inline>
      ),
    },
    { id: 'funcao', header: 'Função', cell: ({ row: { original: u } }) => (u.funcao ? <Badge variant="outline">{u.funcao}</Badge> : <span className="text-muted-foreground">—</span>) },
    { id: 'email', header: 'E-mail', cell: ({ row: { original: u } }) => <span className="text-muted-foreground">{u.email || '—'}</span> },
    { id: 'situacao', header: 'Situação', cell: ({ row: { original: u } }) => <Situacao u={u} /> },
    {
      id: 'acoes', header: '', meta: { align: 'right' },
      // O menu não abre o drawer junto (UC-USR-01 do protótipo): a linha é clicável e responde a
      // Enter/Espaço, e o React propaga clique e tecla do portal do menu até ela.
      cell: ({ row: { original: u } }) => (
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button variant="ghost" size="sm" aria-label={`Ações de ${u.nome}`} onClick={parar} onKeyDown={parar}>
              <MoreHorizontal className="size-4" />
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end" onClick={parar} onKeyDown={parar}>
            <DropdownMenuItem onSelect={() => setDetalhe(u)}>Ver detalhes</DropdownMenuItem>
            {pode.editar && <DropdownMenuItem onSelect={() => abrirForm(u.id)}>Editar usuário</DropdownMenuItem>}
            {pode.editar && !u.voce && <DropdownMenuItem onSelect={() => trocarSituacao(u)}>{u.ativo ? 'Desativar' : 'Ativar'}</DropdownMenuItem>}
            {pode.editar && !u.voce && u.ativo && u.usuario && <DropdownMenuItem onSelect={() => void gerarLink(u)}>Link para criar a senha</DropdownMenuItem>}
            {pode.editar && !u.voce && u.ativo && u.usuario && u.email && <DropdownMenuItem onSelect={() => void enviarConvite(u)}>Enviar convite por e-mail</DropdownMenuItem>}
            {podeExcluir(u) && (
              <>
                <DropdownMenuSeparator />
                <DropdownMenuItem className="text-destructive" onSelect={() => abrirExcluir(u)}>Excluir</DropdownMenuItem>
              </>
            )}
          </DropdownMenuContent>
        </DropdownMenu>
      ),
    },
  ];

  return (
    <div className="pb-8">
      <div data-contract="page-header">
        <PageHeader title="Usuários"
          subtitle={usuariosProp ? <><strong>{usuarios.length}</strong> usuários · {ativos} ativos · {funcoes.length} funções</> : 'quem acessa o sistema'}
          actions={<>
            <Button variant="ghost" asChild><Link href="/roles">Funções</Link></Button>
            {pode.criar && <Button variant="outline" onClick={() => setPlanilha(true)}>Por planilha</Button>}
            {pode.criar && <Button onClick={() => abrirForm()}><Plus className="size-4" /> Novo usuário</Button>}
          </>} />
      </div>

      <Stack gap={4} className="px-6 pt-4">
        <Deferred data="usuarios" fallback={<p className="py-6 text-sm text-muted-foreground">Carregando usuários…</p>}>
          <>
            <div data-contract="kpis">
              <KpiGrid cols={4}>
                <KpiCard label="Total de usuários" value={usuarios.length} />
                <KpiCard label="Ativos" value={ativos} />
                <KpiCard label="Inativos" value={usuarios.length - ativos} />
                <KpiCard label="Funções" value={funcoes.length} />
              </KpiGrid>
            </div>

            <Inline data-contract="toolbar" wrap gap={2}>
              <div className="relative min-w-64 flex-1">
                <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input ref={busca} className="cw-input-icon-left" value={q} onChange={(e) => setQ(e.target.value)}
                  placeholder="Buscar nome, usuário, e-mail ou função…" aria-label="Buscar usuário" />
              </div>
              <div className="w-52">
              <Select value={fFuncao} onValueChange={setFFuncao}>
                <SelectTrigger aria-label="Filtrar por função"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SafeSelectItem value={TODOS}>Todas as funções</SafeSelectItem>
                  {funcoes.map(([f, n]) => <SafeSelectItem key={f} value={f}>{f} ({n})</SafeSelectItem>)}
                </SelectContent>
              </Select>
              </div>
              <div className="w-48">
              <Select value={fSituacao} onValueChange={setFSituacao}>
                <SelectTrigger aria-label="Filtrar por situação"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SafeSelectItem value={TODOS}>Todas as situações</SafeSelectItem>
                  <SafeSelectItem value="ativo">Ativos ({ativos})</SafeSelectItem>
                  <SafeSelectItem value="inativo">Inativos ({usuarios.length - ativos})</SafeSelectItem>
                </SelectContent>
              </Select>
              </div>
              {filtrando && <Button variant="ghost" size="sm" onClick={() => { setFFuncao(TODOS); setFSituacao(TODOS); }}>Limpar</Button>}
              <span className="text-sm text-muted-foreground">{lista.length} de {usuarios.length}</span>
            </Inline>
            {aviso && <p role="status" className="text-sm text-muted-foreground">{aviso}</p>}

            {usuarios.length > 0 ? (
              <div data-contract="usuarios-table">
                <DataTable columns={colunas} data={lista} caption="Usuários do negócio" rowKey={(u) => u.id}
                  onRowClick={(u) => setDetalhe(u)}
                  emptyMessage="Nenhum usuário encontrado. Ajuste a busca ou os filtros de função e situação." />
              </div>
            ) : (
              <div data-contract="vazio">
                <EmptyState title="Nenhum usuário ainda" description="Cadastre quem vai acessar o sistema."
                  action={pode.criar ? <Button onClick={() => abrirForm()}>Cadastrar o primeiro</Button> : undefined} />
              </div>
            )}
          </>
        </Deferred>
      </Stack>

      <Sheet open={!!detalhe} onOpenChange={(v) => !v && setDetalhe(null)}>
        <SheetContent className="w-full overflow-y-auto p-0 sm:max-w-md" data-contract="usuario-drawer">
          <header className="border-b px-5 py-4 pr-12">
            <Inline gap={3}>
              <Avatar aria-hidden className="size-10"><AvatarFallback className="text-sm font-semibold">{detalhe ? iniciais(detalhe) : '?'}</AvatarFallback></Avatar>
              <Stack gap={0}>
                <SheetTitle asChild><h2 className="m-0 text-lg">{detalhe?.nome || 'Usuário'}</h2></SheetTitle>
                <SheetDescription asChild>
                  <p className="text-sm text-muted-foreground">{[detalhe?.usuario ? `@${detalhe.usuario}` : 'sem login', detalhe?.email].filter(Boolean).join(' · ')}</p>
                </SheetDescription>
              </Stack>
            </Inline>
          </header>
          {detalhe && (
            <Stack gap={5} className="p-5 text-sm">
              <Stack gap={2}>
                <h3 className="text-xs font-semibold uppercase text-muted-foreground">Acesso</h3>
                <Grid cols={2} gap={3} asChild><dl>
                  <div><dt className="text-xs text-muted-foreground">Função</dt><dd>{detalhe.funcao ?? '—'}</dd></div>
                  <div><dt className="text-xs text-muted-foreground">Situação</dt><dd><Situacao u={detalhe} /></dd></div>
                  <div><dt className="text-xs text-muted-foreground">Entra no sistema</dt><dd>{detalhe.login ? 'Sim' : 'Não'}</dd></div>
                  <div><dt className="text-xs text-muted-foreground">No sistema desde</dt><dd>{ficha?.desde ?? '—'}</dd></div>
                  <div className="col-span-2"><dt className="text-xs text-muted-foreground">Lojas</dt><dd>{ficha?.lojas ?? '—'}</dd></div>
                  {ficha?.contato && <div><dt className="text-xs text-muted-foreground">Celular</dt><dd>{ficha.contato}</dd></div>}
                  {!!ficha?.comissao && <div><dt className="text-xs text-muted-foreground">Comissão</dt><dd>{ficha.comissao.toLocaleString('pt-BR')}%</dd></div>}
                </dl></Grid>
                <Inline gap={2}><Button variant="outline" size="sm" asChild><Link href="/roles">Ver permissões das funções</Link></Button></Inline>
              </Stack>

              {ficha && (
                <Stack gap={2} data-contract="usuario-vinculos">
                  <h3 className="text-xs font-semibold uppercase text-muted-foreground">O que está no nome dele</h3>
                  <Inline gap={2} wrap>
                    <Badge variant="outline">{ficha.vendas} {ficha.vendas === 1 ? 'venda' : 'vendas'}</Badge>
                    <Badge variant="outline">{ficha.os} {ficha.os === 1 ? 'ordem de serviço' : 'ordens de serviço'}</Badge>
                  </Inline>
                  <p className="text-xs text-muted-foreground">
                    {ficha.vendas + ficha.os > 0
                      ? 'Por isso ele não pode ser excluído: o histórico ficaria sem responsável. Desativar tira o acesso e preserva tudo.'
                      : 'Sem movimento no nome dele: pode ser excluído sem deixar histórico sem responsável.'}
                  </p>
                </Stack>
              )}

              {ficha && ficha.atividade.length > 0 && (
                <Stack gap={2} data-contract="usuario-atividade">
                  <h3 className="text-xs font-semibold uppercase text-muted-foreground">Atividade no cadastro</h3>
                  <Stack gap={1} asChild><ul>
                    {ficha.atividade.map((a, i) => (
                      <li key={i} className="text-xs"><span className="font-medium">{a.acao}</span>{a.por ? ` por ${a.por}` : ''}<span className="text-muted-foreground"> · {a.quando}</span></li>
                    ))}
                  </ul></Stack>
                </Stack>
              )}

              <Inline gap={2} justify="end" className="border-t pt-4">
                {podeExcluir(detalhe) && <Button variant="ghost" className="text-destructive" onClick={() => abrirExcluir(detalhe)}>Excluir</Button>}
                {pode.editar && !detalhe.voce && (
                  <Button variant="outline" disabled={mudandoSituacao} onClick={() => trocarSituacao(detalhe)}>{detalhe.ativo ? 'Desativar' : 'Ativar'}</Button>
                )}
                {pode.editar && <Button onClick={() => abrirForm(detalhe.id)}>Editar usuário</Button>}
              </Inline>
            </Stack>
          )}
        </SheetContent>
      </Sheet>

      <Sheet open={!!form} onOpenChange={(v) => !v && setForm(null)}>
        <SheetContent className="w-full overflow-y-auto p-0 sm:max-w-2xl" data-contract="usuario-form-drawer">
          <header className="border-b px-5 py-4 pr-12">
            <SheetTitle asChild><h2 className="m-0 text-lg">{form?.id ? 'Editar usuário' : 'Novo usuário'}</h2></SheetTitle>
            <SheetDescription asChild>
              <p className="text-sm text-muted-foreground">{form?.id ? 'Campo que você não mexer fica como está.' : 'Quem vai acessar o sistema, vender ou entrar no RH.'}</p>
            </SheetDescription>
          </header>
          {form && <UsuarioForm key={form.id ?? 'novo'} id={form.id} onFechar={() => setForm(null)} onSalvo={salvo} />}
        </SheetContent>
      </Sheet>

      {planilha ? <PessoasPorPlanilha onFechar={() => setPlanilha(false)} onGravou={() => router.reload({ only: ['usuarios'] })} /> : null}

      <AlertDialog open={!!convite} onOpenChange={(v) => !v && setConvite(null)}>
        <AlertDialogContent data-contract="convite">
          <AlertDialogHeader><AlertDialogTitle>Link de {convite?.nome}</AlertDialogTitle></AlertDialogHeader>
          <p className="text-sm text-muted-foreground">Quem abrir cria a senha desta conta. Vale {convite?.dias} dias e uma vez. Envie só para a própria pessoa.</p>
          <Input readOnly aria-label="Link" value={convite?.link ?? ''} onFocus={(e) => e.target.select()} />
          <AlertDialogFooter>
            <AlertDialogCancel>Fechar</AlertDialogCancel>
            <AlertDialogAction onClick={() => { void navigator.clipboard?.writeText(convite?.link ?? ''); setAviso('Link copiado.'); }}>Copiar</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <AlertDialog open={!!excluir} onOpenChange={(v) => !v && setExcluir(null)}>
        <AlertDialogContent data-contract="confirm-excluir">
          <AlertDialogHeader>
            <AlertDialogTitle>{`Excluir ${excluir?.nome ?? ''}?`}</AlertDialogTitle>
          </AlertDialogHeader>
          <p className="text-sm">A pessoa perde o acesso ao sistema. A ação não tem volta pela tela.</p>
          {excluir?.usuario && (
            <Stack gap={1}>
              <label htmlFor="usr-confirma" className="text-sm">Para confirmar, digite <b>{excluir.usuario}</b>.</label>
              <Input id="usr-confirma" value={confirmacao} onChange={(e) => setConfirmacao(e.target.value)} placeholder={excluir.usuario} autoComplete="off" />
            </Stack>
          )}
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction disabled={!liberaExclusao} className="bg-destructive text-white hover:bg-destructive/90" onClick={confirmarExclusao}>Excluir</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}

UsuariosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default UsuariosIndex;
