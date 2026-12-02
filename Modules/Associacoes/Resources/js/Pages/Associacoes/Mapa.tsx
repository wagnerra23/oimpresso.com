// Associacoes/Mapa — mapeamento nacional de associações e grupos + tarefas da rede ([W] 2026-12-02).
// Veio do artifact "Gerente de Associações". Liderança e contatos são internos: só a diretoria vê.
import { useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Search } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

// Vazio, traço ou "(não informada)" vindos do Gerente viram o mesmo traço na tela.
const VAZIO = /^(—|-|–|\(n[ãa]o informad[ao]\)|n\/?a)$/i;
function texto(v: string | null | undefined): string | null {
  const s = (v ?? '').trim();
  return s === '' || VAZIO.test(s) ? null : s;
}

interface Entidade {
  id: number; nome: string; sigla: string | null; uf: string | null; cidade: string | null; cnpj: string | null;
  abertura: string | null; status: string | null; tipo: string | null; verificacao: string | null;
  instagram: string | null; fonte: string | null; homens: boolean; lider: string | null; contato: string | null; obs: string;
}
interface Tarefa { id: number; destino: string | null; titulo: string; detalhe: string | null; feito: boolean }
interface Props { entidades: Entidade[]; tarefas: Tarefa[]; podeEditar: boolean }

function Importar() {
  const form = useForm<{ arquivo: File | null }>({ arquivo: null });
  return (
    <form className="flex flex-wrap items-center gap-2" onSubmit={(e) => { e.preventDefault(); form.post('/associacoes/mapa/importar', { forceFormData: true, preserveScroll: true }); }}>
      <Input type="file" accept="application/json,.json" className="max-w-64" onChange={(e) => form.setData('arquivo', e.target.files?.[0] ?? null)} />
      <Button type="submit" variant="outline" disabled={!form.data.arquivo || form.processing}>Importar do Gerente</Button>
      {form.errors.arquivo && <span className="text-xs text-destructive">{form.errors.arquivo}</span>}
    </form>
  );
}

function Entidades({ entidades }: { entidades: Entidade[] }) {
  const [uf, setUf] = useState('todas');
  const [busca, setBusca] = useState('');
  const ufs = useMemo(() => Array.from(new Set(entidades.map((e) => e.uf ?? '—'))).sort(), [entidades]);
  const lista = useMemo(() => {
    const q = busca.trim().toLowerCase();
    return entidades.filter((e) => (uf === 'todas' || (e.uf ?? '—') === uf)
      && (q === '' || [e.nome, e.sigla, e.cidade, e.cnpj, e.lider, e.status].join(' ').toLowerCase().includes(q)));
  }, [entidades, uf, busca]);

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-3">
        <Select value={uf} onValueChange={setUf}>
          <SelectTrigger className="w-44" aria-label="UF"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value="todas">Todas as UFs</SelectItem>
            {ufs.map((u) => <SelectItem key={u} value={u}>{u} · {entidades.filter((e) => (e.uf ?? '—') === u).length}</SelectItem>)}
          </SelectContent>
        </Select>
        <div className="relative min-w-60 flex-1">
          <Search className="absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
          <Input className="pl-8" placeholder="Buscar nome, cidade, CNPJ ou liderança" value={busca} onChange={(e) => setBusca(e.target.value)} />
        </div>
        <span className="text-sm text-muted-foreground">{lista.length} de {entidades.length}</span>
      </div>
      <Card>
        <CardContent className="overflow-x-auto p-0">
          <table className="w-full text-sm">
            <thead>
              <tr className="text-left text-muted-foreground">
                <th className="px-4 py-2 font-medium">Entidade</th>
                <th className="px-4 py-2 font-medium">Onde</th>
                <th className="px-4 py-2 font-medium">CNPJ · abertura</th>
                <th className="px-4 py-2 font-medium">Liderança</th>
                <th className="px-4 py-2 font-medium">Contato</th>
              </tr>
            </thead>
            <tbody>
              {lista.map((e) => (
                <tr key={e.id} className="border-t border-border align-top">
                  <td className="px-4 py-2">
                    <span className="font-medium">{e.sigla ? `${e.sigla} · ` : ''}{e.nome}</span>
                    <div className="mt-1 flex flex-wrap gap-1">
                      {e.status && <Badge variant={e.status === 'ativa' ? 'success' : 'neutral'}>{e.status}</Badge>}
                      {e.homens && <Badge variant="info">tem homens</Badge>}
                      {e.verificacao && /não/i.test(e.verificacao) && <Badge variant="warning">não verificada</Badge>}
                    </div>
                  </td>
                  <td className="px-4 py-2 whitespace-nowrap">{[texto(e.cidade), texto(e.uf)].filter(Boolean).join('/') || <span className="text-muted-foreground">—</span>}</td>
                  <td className="px-4 py-2 whitespace-nowrap tabular-nums">{texto(e.cnpj) ?? <span className="text-muted-foreground">—</span>}<div className="text-xs text-muted-foreground">{e.abertura ?? ''}</div></td>
                  <td className="px-4 py-2">{texto(e.lider) ?? <span className="text-muted-foreground">—</span>}</td>
                  <td className="max-w-80 px-4 py-2">
                    {e.contato && <Badge variant="neutral">{e.contato}</Badge>}
                    {e.obs && <p className="mt-1 text-xs text-muted-foreground">{e.obs}</p>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </CardContent>
      </Card>
    </div>
  );
}

function Tarefas({ tarefas, podeEditar }: { tarefas: Tarefa[]; podeEditar: boolean }) {
  const abertas = tarefas.filter((t) => !t.feito);
  const feitas = tarefas.filter((t) => t.feito);
  const grupos = Array.from(new Set(abertas.map((t) => t.destino ?? 'Outras')));
  const marcar = (t: Tarefa, feito: boolean) => router.post(`/associacoes/tarefas/${t.id}`, { feito }, { preserveScroll: true, preserveState: true });
  const Linha = ({ t }: { t: Tarefa }) => (
    <li className="flex items-start gap-3 py-2">
      <Checkbox checked={t.feito} disabled={!podeEditar} onCheckedChange={(v) => marcar(t, v === true)} className="mt-0.5" aria-label={t.titulo} />
      <div className="flex flex-col">
        <span className={t.feito ? 'text-muted-foreground line-through' : 'font-medium'}>{t.titulo}</span>
        {t.detalhe && <span className="text-xs text-muted-foreground">{t.detalhe}</span>}
      </div>
    </li>
  );
  return (
    <div className="flex flex-col gap-6">
      {grupos.map((g) => (
        <Card key={g}>
          <CardHeader><CardTitle>{g} <span className="text-sm font-normal text-muted-foreground">· {abertas.filter((t) => (t.destino ?? 'Outras') === g).length}</span></CardTitle></CardHeader>
          <CardContent><ul className="divide-y divide-border">{abertas.filter((t) => (t.destino ?? 'Outras') === g).map((t) => <Linha key={t.id} t={t} />)}</ul></CardContent>
        </Card>
      ))}
      {feitas.length > 0 && (
        <details className="rounded-lg border border-border px-5 py-3">
          <summary className="cursor-pointer text-sm font-medium">Concluídas (arquivo) · {feitas.length}</summary>
          <ul className="mt-2 divide-y divide-border">{feitas.map((t) => <Linha key={t.id} t={t} />)}</ul>
        </details>
      )}
      {tarefas.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma tarefa. Importe o export do Gerente.</p>}
    </div>
  );
}

export default function Mapa({ entidades, tarefas, podeEditar }: Props) {
  const [aba, setAba] = useState('entidades');
  const ufs = new Set(entidades.map((e) => e.uf).filter(Boolean)).size;
  return (
    <AppShellV2>
      <PageHeader
        title="Mapeamento e tarefas"
        subtitle={`${entidades.length} entidades em ${ufs} UFs · ${tarefas.filter((t) => !t.feito).length} tarefas abertas · só o administrador vê`}
        actions={podeEditar ? <Importar /> : undefined}
      />
      <div className="flex flex-col gap-4 p-6">
        <Segmented value={aba} onValueChange={setAba} options={[
          { value: 'entidades', label: `Entidades · ${entidades.length}` },
          { value: 'tarefas', label: `Tarefas · ${tarefas.filter((t) => !t.feito).length}` },
        ]} />
        {aba === 'entidades' ? <Entidades entidades={entidades} /> : <Tarefas tarefas={tarefas} podeEditar={podeEditar} />}
      </div>
    </AppShellV2>
  );
}
