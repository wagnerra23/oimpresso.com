// @docvault
//   tela: /essentials/document
//   module: Essentials
//   status: implementada
//   rules: R-ESSE-001
//   tests: Modules/Essentials/Tests/Feature/DocumentsIndexTest

import AppShellV2 from '@/Layouts/AppShellV2';
import EssentialsFalhaDeCarga from '../_components/EssentialsFalhaDeCarga';
import { Deferred, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Skeleton } from '@/Components/ui/skeleton';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { PageHeader } from '@/Components/PageHeader';
import SubNav from '@/Components/shared/SubNav';
import { Card, CardContent } from '@/Components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import {
  Download,
  Eye,
  FileText,
  FolderUp,
  Mail,
  Plus,
  Search,
  Share2,
  Trash2,
  Users as UsersIcon,
} from 'lucide-react';

interface Doc {
  id: number;
  name: string;
  display_name: string;
  description: string | null;
  type: 'document' | 'memos';
  user_id: number;
  is_mine: boolean;
  shared_by: string;
  created_at: string | null;
  /** Bytes do arquivo em disco (só `document`); `null` em memorando ou arquivo ausente. */
  size_bytes?: number | null;
}

interface Props {
  // documents e memos vêm via Inertia::defer — undefined no first render
  documents?: Doc[];
  memos?: Doc[];
  initialTab: 'documents' | 'memos';
  me: number;
}

interface Option { id: number; label: string; }

/** Extensão do arquivo pelo nome exibido ("contrato.pdf" → "PDF"); sem extensão, nada. */
const extensao = (nome: string) => {
  const m = /\.([a-z0-9]{1,5})$/i.exec(nome);
  return m?.[1] ? m[1].toUpperCase() : null;
};
/** Tamanho legível em pt-BR (1 casa): `null` vira travessão — ausência não é zero. */
const formatarTamanho = (bytes: number | null | undefined) => {
  if (bytes === null || bytes === undefined || bytes < 0) return '—';
  if (bytes < 1024) return `${bytes} B`;
  const fmt = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 1 });
  if (bytes < 1024 * 1024) return `${fmt(bytes / 1024)} KB`;
  if (bytes < 1024 * 1024 * 1024) return `${fmt(bytes / (1024 * 1024))} MB`;
  return `${fmt(bytes / (1024 * 1024 * 1024))} GB`;
};
interface ShareState {
  users: Option[];
  roles: Option[];
  shared_user_ids: number[];
  shared_role_ids: number[];
  document_id: number;
}

export default function DocumentsIndex({ documents, memos, initialTab }: Props) {
  const [tab, setTab] = useState<'documents' | 'memos'>(initialTab);

  const [uploadOpen, setUploadOpen] = useState(false);
  const [memoOpen, setMemoOpen] = useState(false);
  const [memoView, setMemoView] = useState<Doc | null>(null);

  const [deleteTarget, setDeleteTarget] = useState<Doc | null>(null);

  const [shareState, setShareState] = useState<ShareState | null>(null);
  const [shareLoading, setShareLoading] = useState(false);

  const [busca, setBusca] = useState('');
  const campoBusca = useRef<HTMLInputElement>(null);

  // `/` foca a busca (padrão do módulo). Não dispara com foco num campo nem com modificador.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const el = e.target as HTMLElement | null;
      if (!el || el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.isContentEditable) return;
      if (e.metaKey || e.ctrlKey || e.altKey) return;
      if (e.key === '/') { e.preventDefault(); campoBusca.current?.focus(); }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  // Form: Upload (tipo document)
  // TODO inertia-v3: revisar timing reset (agora so no onFinish)
  const uploadForm = useForm<{ name: File | null; description: string }>({
    name: null,
    description: '',
  });

  // Form: Memo
  // TODO inertia-v3: revisar timing reset (agora so no onFinish)
  const memoForm = useForm<{ name: string; body: string }>({
    name: '',
    body: '',
  });

  useEffect(() => {
    // Sincroniza URL quando troca tab (mantém ?type=memos)
    const expected = tab === 'memos' ? '/essentials/document?type=memos' : '/essentials/document';
    if (window.location.pathname + window.location.search !== expected) {
      window.history.replaceState(null, '', expected);
    }
  }, [tab]);

  const submitUpload = (e: FormEvent) => {
    e.preventDefault();
    if (!uploadForm.data.name) {
      toast.error('Selecione um arquivo.');
      return;
    }
    uploadForm.post('/essentials/document', {
      forceFormData: true,
      onSuccess: () => {
        toast.success('Arquivo enviado.');
        const input = document.getElementById('document-file') as HTMLInputElement | null;
        if (input) input.value = '';
        setUploadOpen(false);
      },
      onError: () => toast.error('O arquivo não foi enviado: confira o tipo e o tamanho e tente de novo.'),
      onFinish: () => uploadForm.reset(),
    });
  };

  const submitMemo = (e: FormEvent) => {
    e.preventDefault();
    memoForm.post('/essentials/document', {
      onSuccess: () => {
        toast.success('Memo criado.');
        setMemoOpen(false);
        setTab('memos');
      },
      onError: () => toast.error('Não salvou: revise os campos marcados em vermelho.'),
      onFinish: () => memoForm.reset(),
    });
  };

  const confirmDelete = () => {
    if (!deleteTarget) return;
    router.delete(`/essentials/document/${deleteTarget.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        toast.success('Removido.');
        setDeleteTarget(null);
      },
      onError: () => toast.error('Não foi possível remover. Tente de novo.'),
    });
  };

  const openShare = async (doc: Doc) => {
    setShareLoading(true);
    setShareState({ users: [], roles: [], shared_user_ids: [], shared_role_ids: [], document_id: doc.id });
    try {
      const res = await fetch(`/essentials/document-share/${doc.id}/edit`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      setShareState({
        users: data.users ?? [],
        roles: data.roles ?? [],
        shared_user_ids: data.shared_user_ids ?? [],
        shared_role_ids: data.shared_role_ids ?? [],
        document_id: data.document_id ?? doc.id,
      });
    } catch {
      toast.error('Não consegui abrir os compartilhamentos. Tente de novo.');
      setShareState(null);
    } finally {
      setShareLoading(false);
    }
  };

  const toggleShareUser = (id: number) => {
    setShareState((prev) =>
      prev
        ? {
            ...prev,
            shared_user_ids: prev.shared_user_ids.includes(id)
              ? prev.shared_user_ids.filter((u) => u !== id)
              : [...prev.shared_user_ids, id],
          }
        : prev
    );
  };

  const toggleShareRole = (id: number) => {
    setShareState((prev) =>
      prev
        ? {
            ...prev,
            shared_role_ids: prev.shared_role_ids.includes(id)
              ? prev.shared_role_ids.filter((r) => r !== id)
              : [...prev.shared_role_ids, id],
          }
        : prev
    );
  };

  const submitShare = async () => {
    if (!shareState) return;
    try {
      const res = await fetch('/essentials/document-share', {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN':
            document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
        },
        credentials: 'same-origin',
        body: JSON.stringify({
          document_id: shareState.document_id,
          user: shareState.shared_user_ids,
          role: shareState.shared_role_ids,
        }),
      });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      toast.success('Compartilhamentos atualizados.');
      setShareState(null);
    } catch {
      toast.error('Os compartilhamentos não foram salvos. Tente de novo.');
    }
  };

  const openMemoView = async (memo: Doc) => {
    // Enriquece via endpoint show() (memo description já vem no listing, mas
    // padronizamos — também serve se mudar shape futuro).
    setMemoView(memo);
  };

  const docs = documents ?? [];
  const memoList = memos ?? [];
  const todos = tab === 'documents' ? docs : memoList;

  // Busca no que já chegou (nome + descrição) — sem ida ao banco, como na Base de conhecimento.
  const termo = busca.trim().toLowerCase();
  const rows = termo
    ? todos.filter((d) => `${d.display_name} ${d.description ?? ''}`.toLowerCase().includes(termo))
    : todos;

  return (
    <>
      <div className="mx-auto max-w-6xl p-6 space-y-4">
        <div data-contract="cabecalho">
          <PageHeader
            leading={tab === 'memos' ? <Mail size={18} aria-hidden /> : <FileText size={18} aria-hidden />}
            title={tab === 'memos' ? 'Todas as notas' : 'Todos os documentos'}
            subtitle={tab === 'memos'
              ? 'Avisos e memorandos internos em texto.'
              : 'Arquivos compartilhados com a equipe.'}
            actions={
              tab === 'documents' ? (
                <Button onClick={() => setUploadOpen(true)}>
                  <FolderUp size={14} aria-hidden /> Adicionar
                </Button>
              ) : (
                <Button onClick={() => setMemoOpen(true)}>
                  <Plus size={14} aria-hidden /> Adicionar
                </Button>
              )
            }
          />
        </div>

        {/* Abas: SubNav do DS em modo controlado (switch in-page; a URL só acompanha via replaceState). */}
        <div className="flex flex-wrap items-end gap-3">
          <SubNav
            ariaLabel="Tipo de arquivo"
            value={tab}
            onChange={(v) => { setTab(v as 'documents' | 'memos'); setBusca(''); }}
            items={[
              { value: 'documents', label: 'Documentos', icon: 'file-text', badge: docs.length },
              { value: 'memos', label: 'Memorandos', icon: 'mail', badge: memoList.length },
            ]}
          />
          <div className="relative mb-2 ml-auto w-full sm:w-64">
            <Search
              size={14}
              aria-hidden
              className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground"
            />
            <Input
              ref={campoBusca}
              type="search"
              value={busca}
              onChange={(e) => setBusca(e.target.value)}
              placeholder={tab === 'memos' ? 'Buscar memorando  /' : 'Buscar documento  /'}
              aria-label={tab === 'memos' ? 'Buscar memorando pelo título ou descrição' : 'Buscar documento pelo nome ou descrição'}
              aria-keyshortcuts="/"
              className="pl-8"
            />
          </div>
        </div>

        <EssentialsFalhaDeCarga titulo="Não foi possível carregar os documentos e memorandos." data={['documents', 'memos']} fallback={<Skeleton className="h-64 w-full" />}>
        <Deferred data={['documents', 'memos']} fallback={<Skeleton className="h-64 w-full" />}>
        <Card>
          <CardContent className="p-0">
            {rows.length === 0 && termo ? (
              <div className="flex flex-col items-center gap-3 p-12 text-center text-sm text-muted-foreground" role="status">
                <p>Nada encontrado para "{busca.trim()}".</p>
                <Button variant="outline" size="sm" onClick={() => setBusca('')}>Limpar busca</Button>
              </div>
            ) : rows.length === 0 ? (
              // O protótipo não usa o vazio pra repetir o óbvio: usa pra dizer PRA QUE
              // serve o artefato, que é o que falta a quem abre a tela pela 1ª vez.
              // Aqui só existe o estado "primeira vez": esta tela não tem filtro.
              <div className="p-12 text-center" data-contract="vazio">
                {tab === 'memos' ? <Mail size={32} aria-hidden="true" className="mx-auto mb-2 opacity-50" />
                                 : <FileText size={32} aria-hidden="true" className="mx-auto mb-2 opacity-50" />}
                <p className="text-sm font-medium">
                  {tab === 'memos' ? 'Nenhum memorando' : 'Nenhum documento'}
                </p>
                <p className="mx-auto mt-1 max-w-md text-sm text-muted-foreground">
                  {tab === 'memos'
                    ? 'Memorando é o recado que fica: regra de balcão, plantão de feriado, prazo do mês. Publique o primeiro em Adicionar.'
                    : 'Aqui ficam contrato, apólice, tabela de preços e perfil de cor — o que a equipe precisa achar sem pedir no WhatsApp.'}
                </p>
                <Button
                  size="sm"
                  className="mt-4"
                  onClick={() => (tab === 'memos' ? setMemoOpen(true) : setUploadOpen(true))}
                >
                  <Plus size={14} aria-hidden /> Adicionar
                </Button>
              </div>
            ) : (
              <div className="overflow-x-auto" data-contract="tabela">
                <table className="w-full text-sm">
                  <caption className="sr-only">
                    {tab === 'memos' ? 'Memorandos' : 'Documentos'} visíveis para você
                  </caption>
                  <thead className="border-b border-border bg-muted/30 text-xs text-muted-foreground">
                    <tr>
                      <th scope="col" className="text-left p-3 font-medium">{tab === 'memos' ? 'Título' : 'Nome'}</th>
                      <th scope="col" className="hidden text-left p-3 font-medium sm:table-cell">Descrição</th>
                      <th scope="col" className="text-left p-3 font-medium">
                        {tab === 'memos' ? 'Data de criação' : 'Data do upload'}
                      </th>
                      {tab === 'documents' && (
                        <th scope="col" className="text-right p-3 font-medium">Tamanho</th>
                      )}
                      <th scope="col" className="text-right p-3 font-medium">Ações</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {rows.map((d) => (
                      <tr key={d.id} className="hover:bg-accent/30">
                        <td className="p-3">
                          <div className="flex items-center gap-2 font-medium">
                            <span className="break-words">{d.display_name}</span>
                            {tab === 'documents' && extensao(d.display_name) && (
                              <Badge variant="outline" className="shrink-0 text-[10px]">{extensao(d.display_name)}</Badge>
                            )}
                          </div>
                          {!d.is_mine && d.shared_by && (
                            <div className="text-xs text-muted-foreground flex items-center gap-1">
                              <UsersIcon size={12} aria-hidden /> Compartilhado por {d.shared_by}
                            </div>
                          )}
                          {d.description && (
                            <div className="text-xs text-muted-foreground sm:hidden">{d.description}</div>
                          )}
                        </td>
                        <td className="hidden p-3 text-xs text-muted-foreground max-w-md truncate sm:table-cell" title={d.description ?? undefined}>
                          {d.description ?? '—'}
                        </td>
                        <td className="p-3 text-xs">{d.created_at ?? '—'}</td>
                        {tab === 'documents' && (
                          <td className="p-3 text-right text-xs tabular-nums" data-contract="tamanho">
                            {formatarTamanho(d.size_bytes)}
                          </td>
                        )}
                        <td className="p-3 text-right">
                          <div className="flex justify-end gap-1">
                            {tab === 'documents' ? (
                              <Button size="sm" variant="outline" asChild>
                                <a href={`/essentials/document/download/${d.id}`} download className="text-xs gap-1">
                                  <Download size={12} aria-hidden /> Baixar
                                </a>
                              </Button>
                            ) : (
                              <Button size="sm" variant="outline" onClick={() => openMemoView(d)} className="text-xs gap-1">
                                <Eye size={12} aria-hidden /> Ver
                              </Button>
                            )}
                            {d.is_mine && (
                              <>
                                <Button
                                  size="icon-sm"
                                  variant="outline"
                                  onClick={() => openShare(d)}
                                  aria-label={`Compartilhar ${d.display_name}`}
                                  title="Compartilhar"
                                >
                                  <Share2 size={14} aria-hidden />
                                </Button>
                                <Button
                                  size="icon-sm"
                                  variant="ghost"
                                  className="text-destructive hover:text-destructive"
                                  onClick={() => setDeleteTarget(d)}
                                  aria-label={`Remover ${d.display_name}`}
                                  title="Remover"
                                >
                                  <Trash2 size={14} aria-hidden />
                                </Button>
                              </>
                            )}
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </CardContent>
        </Card>
        </Deferred>
        </EssentialsFalhaDeCarga>
      </div>

      {/* Upload dialog */}
      <Dialog open={uploadOpen} onOpenChange={setUploadOpen}>
        <DialogContent>
          <form onSubmit={submitUpload}>
            <DialogHeader>
              <DialogTitle>Enviar arquivo</DialogTitle>
              <DialogDescription>
                Arquivos ficam disponíveis para você. Compartilhe via ícone <Share2 size={12} className="inline" /> após o upload.
              </DialogDescription>
            </DialogHeader>
            <div className="py-4 space-y-3">
              <div className="space-y-1">
                <Label htmlFor="document-file">Arquivo *</Label>
                <Input
                  id="document-file"
                  type="file"
                  onChange={(e) => uploadForm.setData('name', e.target.files?.[0] ?? null)}
                  required
                />
                {uploadForm.progress && (
                  <div className="h-1.5 bg-muted rounded overflow-hidden mt-1">
                    <div
                      className="h-full bg-primary transition-all"
                      style={{ width: `${uploadForm.progress.percentage ?? 0}%` }}
                    />
                  </div>
                )}
                {uploadForm.errors.name && <p className="text-xs text-destructive">{uploadForm.errors.name}</p>}
              </div>
              <div className="space-y-1">
                <Label htmlFor="upload-description">Descrição (opcional)</Label>
                <Textarea
                  id="upload-description"
                  rows={3}
                  value={uploadForm.data.description}
                  onChange={(e) => uploadForm.setData('description', e.target.value)}
                />
              </div>
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setUploadOpen(false)}>Cancelar</Button>
              <Button type="submit" disabled={uploadForm.processing}>Enviar</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Memo dialog */}
      <Dialog open={memoOpen} onOpenChange={setMemoOpen}>
        <DialogContent>
          <form onSubmit={submitMemo}>
            <DialogHeader>
              <DialogTitle>Novo memo</DialogTitle>
              <DialogDescription>Aviso em texto compartilhado com a equipe.</DialogDescription>
            </DialogHeader>
            <div className="py-4 space-y-3">
              <div className="space-y-1">
                <Label htmlFor="memo-name">Título *</Label>
                <Input
                  id="memo-name"
                  value={memoForm.data.name}
                  onChange={(e) => memoForm.setData('name', e.target.value)}
                  required
                />
                {memoForm.errors.name && <p className="text-xs text-destructive">{memoForm.errors.name}</p>}
              </div>
              <div className="space-y-1">
                <Label htmlFor="memo-body">Corpo *</Label>
                <Textarea
                  id="memo-body"
                  rows={6}
                  value={memoForm.data.body}
                  onChange={(e) => memoForm.setData('body', e.target.value)}
                  required
                />
                {memoForm.errors.body && <p className="text-xs text-destructive">{memoForm.errors.body}</p>}
              </div>
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setMemoOpen(false)}>Cancelar</Button>
              <Button type="submit" disabled={memoForm.processing}>Criar</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Memo view */}
      <Dialog open={memoView !== null} onOpenChange={(open) => !open && setMemoView(null)}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>{memoView?.display_name}</DialogTitle>
            <DialogDescription>
              {memoView?.created_at} {memoView?.shared_by ? `· por ${memoView.shared_by}` : ''}
            </DialogDescription>
          </DialogHeader>
          <div className="prose prose-sm dark:prose-invert max-w-none whitespace-pre-wrap">
            {memoView?.description}
          </div>
        </DialogContent>
      </Dialog>

      {/* Share dialog */}
      <Dialog open={shareState !== null} onOpenChange={(open) => !open && setShareState(null)}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <Share2 size={16} /> Compartilhar
            </DialogTitle>
            <DialogDescription>
              Escolha usuários ou papéis que terão acesso ao arquivo/memo.
            </DialogDescription>
          </DialogHeader>
          {shareLoading ? (
            <div className="py-6 text-center text-sm text-muted-foreground">Carregando…</div>
          ) : shareState ? (
            <div className="py-3 space-y-4">
              <div>
                <Label className="mb-2 block">Usuários</Label>
                <div className="flex flex-wrap gap-1.5 max-h-40 overflow-y-auto p-2 border border-border rounded">
                  {shareState.users.map((u) => {
                    const selected = shareState.shared_user_ids.includes(u.id);
                    return (
                      <button
                        key={u.id}
                        type="button"
                        onClick={() => toggleShareUser(u.id)}
                        className={`px-2 py-0.5 rounded text-xs border transition ${
                          selected
                            ? 'bg-primary text-primary-foreground border-primary'
                            : 'bg-background hover:bg-accent border-border'
                        }`}
                      >
                        {u.label}
                      </button>
                    );
                  })}
                </div>
              </div>
              <div>
                <Label className="mb-2 block">Papéis (roles)</Label>
                <div className="flex flex-wrap gap-1.5 p-2 border border-border rounded">
                  {shareState.roles.length === 0 ? (
                    <span className="text-xs text-muted-foreground">Nenhum papel disponível.</span>
                  ) : (
                    shareState.roles.map((r) => {
                      const selected = shareState.shared_role_ids.includes(r.id);
                      return (
                        <button
                          key={r.id}
                          type="button"
                          onClick={() => toggleShareRole(r.id)}
                          className={`px-2 py-0.5 rounded text-xs border transition ${
                            selected
                              ? 'bg-primary text-primary-foreground border-primary'
                              : 'bg-background hover:bg-accent border-border'
                          }`}
                        >
                          {r.label}
                        </button>
                      );
                    })
                  )}
                </div>
              </div>
            </div>
          ) : null}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setShareState(null)}>
              Cancelar
            </Button>
            <Button type="button" onClick={submitShare} disabled={shareLoading}>
              Salvar
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <AlertDialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Remover {deleteTarget?.type === 'memos' ? 'memo' : 'arquivo'}?</AlertDialogTitle>
            <AlertDialogDescription>
              "{deleteTarget?.display_name}" será apagado junto com seus compartilhamentos.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              onClick={confirmDelete}
              className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
            >
              Remover
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}

DocumentsIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Documentos" breadcrumbItems={[{ label: 'Essentials' }, { label: 'Documentos' }]}>
    {page}
  </AppShellV2>
);

