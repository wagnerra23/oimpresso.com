// Associacoes/Leis — biblioteca de leis da rede ([W] 2026-12-02). Cadastra uma vez: aparece no
// dossiê de toda associação da mesma cidade/UF e, marcada "publicar no site", em /direitos/leis.
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import SuperadminTabs from '@/Components/shared/SuperadminTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Textarea } from '@/Components/ui/textarea';

interface Lei {
  id: number; nivel: string; uf: string | null; cidade: string | null; numero: string; data: string | null;
  titulo: string; resumo: string | null; como_usar: string | null; situacao: string; confianca: string | null;
  oficial: string | null; nota: string | null; publicar_site: boolean;
}
interface Props { leis: Lei[]; cidadesDaRede: string[]; podeEditar: boolean }

const NIVEL: Record<string, string> = { federal: 'Federal', estadual: 'Estadual', municipal: 'Municipal', outro: 'Outro / referência' };
const SITUACAO: Record<string, { rotulo: string; variante: 'success' | 'warning' | 'info' }> = {
  vigor: { rotulo: 'Em vigor', variante: 'success' },
  verificacao: { rotulo: 'Conferir', variante: 'warning' },
  proposta: { rotulo: 'Projeto de lei', variante: 'info' },
};

const SEM_SITUACAO = { rotulo: 'Conferir', variante: 'warning' as const };

function onde(l: Lei) {
  if (l.nivel === 'federal') return 'Brasil';
  if (l.nivel === 'estadual') return l.uf ?? '';
  return [l.cidade, l.uf].filter(Boolean).join('/');
}

function Formulario({ lei, cidades, onClose }: { lei: Lei | null; cidades: string[]; onClose: () => void }) {
  const form = useForm({
    nivel: lei?.nivel ?? 'municipal',
    uf: lei?.uf ?? 'SC',
    cidade: lei?.cidade ?? '',
    numero: lei?.numero ?? '',
    data: lei?.data ?? '',
    titulo: lei?.titulo ?? '',
    resumo: lei?.resumo ?? '',
    como_usar: lei?.como_usar ?? '',
    situacao: lei?.situacao ?? 'vigor',
    confianca: lei?.confianca ?? 'alta',
    oficial: lei?.oficial ?? '',
    nota: lei?.nota ?? '',
    publicar_site: lei?.publicar_site ?? false,
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    const opcoes = { preserveScroll: true, onSuccess: onClose };
    if (lei) form.put(`/associacoes/leis/${lei.id}`, opcoes); else form.post('/associacoes/leis', opcoes);
  };
  const erro = (k: keyof typeof form.data) => form.errors[k] && <p role="alert" className="text-xs text-destructive">{form.errors[k]}</p>;

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        <SheetHeader>
          <SheetTitle>{lei ? lei.numero : 'Nova lei'}</SheetTitle>
          <SheetDescription>Aparece no dossiê de toda associação da mesma cidade ou UF.</SheetDescription>
        </SheetHeader>
        <form onSubmit={enviar} className="flex flex-col gap-4 px-4 pb-6">
          <div className="flex flex-col gap-1.5">
            <Label id="lei-nivel">Vale em</Label>
            <Segmented aria-labelledby="lei-nivel" value={form.data.nivel} onValueChange={(v) => form.setData('nivel', v)}
              options={Object.entries(NIVEL).map(([value, label]) => ({ value, label }))} />
          </div>
          {form.data.nivel !== 'federal' && (
            <div className="grid grid-cols-[6rem_1fr] gap-3">
              <div className="flex flex-col gap-1.5"><Label htmlFor="uf">UF</Label>
                <Input id="uf" maxLength={2} value={form.data.uf} onChange={(e) => form.setData('uf', e.target.value.toUpperCase())} />{erro('uf')}</div>
              {form.data.nivel !== 'estadual' && (
                <div className="flex flex-col gap-1.5"><Label htmlFor="cidade">Cidade</Label>
                  <Input id="cidade" list="cidades-rede" value={form.data.cidade} onChange={(e) => form.setData('cidade', e.target.value)} />
                  <datalist id="cidades-rede">{cidades.map((c) => <option key={c} value={c} />)}</datalist>{erro('cidade')}</div>
              )}
            </div>
          )}
          <div className="grid grid-cols-[1fr_9rem] gap-3">
            <div className="flex flex-col gap-1.5"><Label htmlFor="numero">Número</Label>
              <Input id="numero" placeholder="Lei 8.394" value={form.data.numero} onChange={(e) => form.setData('numero', e.target.value)} />{erro('numero')}</div>
            <div className="flex flex-col gap-1.5"><Label htmlFor="data">Data</Label>
              <Input id="data" placeholder="13/07/2023" value={form.data.data} onChange={(e) => form.setData('data', e.target.value)} /></div>
          </div>
          <div className="flex flex-col gap-1.5"><Label htmlFor="titulo">Assunto</Label>
            <Input id="titulo" placeholder="Pessoa com deficiência no município" value={form.data.titulo} onChange={(e) => form.setData('titulo', e.target.value)} />{erro('titulo')}</div>
          <div className="flex flex-col gap-1.5"><Label htmlFor="resumo">O que diz</Label>
            <Textarea id="resumo" rows={3} value={form.data.resumo} onChange={(e) => form.setData('resumo', e.target.value)} /></div>
          <div className="flex flex-col gap-1.5"><Label htmlFor="como_usar">Como usar</Label>
            <Textarea id="como_usar" rows={3} value={form.data.como_usar} onChange={(e) => form.setData('como_usar', e.target.value)} /></div>
          <div className="grid grid-cols-2 gap-3">
            <div className="flex flex-col gap-1.5"><Label htmlFor="lei-situacao">Situação</Label>
              <Select value={form.data.situacao} onValueChange={(v) => form.setData('situacao', v)}>
                <SelectTrigger id="lei-situacao"><SelectValue /></SelectTrigger>
                <SelectContent>{Object.entries(SITUACAO).map(([k, s]) => <SelectItem key={k} value={k}>{s.rotulo}</SelectItem>)}</SelectContent>
              </Select></div>
            <div className="flex flex-col gap-1.5"><Label htmlFor="lei-confianca">Confiança</Label>
              <Select value={form.data.confianca} onValueChange={(v) => form.setData('confianca', v)}>
                <SelectTrigger id="lei-confianca"><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem value="alta">Alta</SelectItem><SelectItem value="media">Média</SelectItem><SelectItem value="baixa">Baixa</SelectItem></SelectContent>
              </Select></div>
          </div>
          <div className="flex flex-col gap-1.5"><Label htmlFor="oficial">Link oficial ou fonte</Label>
            <Input id="oficial" placeholder="https://" value={form.data.oficial} onChange={(e) => form.setData('oficial', e.target.value)} />{erro('oficial')}</div>
          <div className="flex flex-col gap-1.5"><Label htmlFor="nota">Nota</Label>
            <Input id="nota" value={form.data.nota} onChange={(e) => form.setData('nota', e.target.value)} /></div>
          <div className="flex items-center gap-2 text-sm">
            <Checkbox id="publicar_site" checked={form.data.publicar_site} onCheckedChange={(v) => form.setData('publicar_site', v === true)} />
            <Label htmlFor="publicar_site">Publicar no site (/direitos/leis) — só lei conferida no texto oficial</Label>
          </div>
          <div className="flex gap-2">
            <Button type="submit" disabled={form.processing}>{lei ? 'Salvar' : 'Cadastrar lei'}</Button>
            <Button type="button" variant="ghost" onClick={onClose}>Cancelar</Button>
          </div>
        </form>
      </SheetContent>
    </Sheet>
  );
}

export default function Leis({ leis, cidadesDaRede, podeEditar }: Props) {
  const [nivel, setNivel] = useState('todas');
  const [busca, setBusca] = useState('');
  const [aberta, setAberta] = useState<Lei | null | 'nova'>(null);
  const [apagando, setApagando] = useState<number | null>(null);

  const filtradas = useMemo(() => {
    const q = busca.trim().toLowerCase();
    return leis.filter((l) => (nivel === 'todas' || l.nivel === nivel)
      && (q === '' || [l.numero, l.titulo, l.resumo, l.cidade, l.uf].join(' ').toLowerCase().includes(q)));
  }, [leis, nivel, busca]);

  const contagem = (n: string) => leis.filter((l) => l.nivel === n).length;

  return (
    <>
      <PageHeader
        title="Biblioteca de leis"
        below={<SuperadminTabs />}
        subtitle={`${leis.length} leis · ${leis.filter((l) => l.publicar_site).length} no site`}
        actions={podeEditar ? (
          <div className="flex gap-2">
            {leis.length === 0 && <Button variant="outline" onClick={() => router.post('/associacoes/leis/importar-site', {}, { preserveScroll: true })}>Trazer leis do site</Button>}
            <Button onClick={() => setAberta('nova')}><Plus className="size-4" aria-hidden="true" /> Nova lei</Button>
          </div>
        ) : undefined}
      />
      <div className="flex flex-col gap-4 p-6">
        <div className="flex flex-wrap items-center gap-3">
          <Segmented aria-label="Filtrar por onde a lei vale" value={nivel} onValueChange={setNivel} options={[
            { value: 'todas', label: `Todas · ${leis.length}` },
            { value: 'federal', label: `Federais · ${contagem('federal')}` },
            { value: 'estadual', label: `Estaduais · ${contagem('estadual')}` },
            { value: 'municipal', label: `Municipais · ${contagem('municipal')}` },
            { value: 'outro', label: `Referências · ${contagem('outro')}` },
          ]} />
          <div className="relative min-w-60 flex-1">
            <Search className="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" aria-hidden="true" />
            <Input type="search" aria-label="Buscar lei por número, assunto ou cidade" className="cw-input-icon-left" placeholder="Buscar número, assunto ou cidade" value={busca} onChange={(e) => setBusca(e.target.value)} />
          </div>
        </div>
        <Card>
          <CardContent className="p-0">
            {filtradas.length === 0 ? (
              <div className="flex flex-wrap items-center gap-3 p-6" role="status">
                <p className="text-sm text-muted-foreground">{leis.length === 0 ? 'Biblioteca vazia. Traga as leis do site ou cadastre a primeira.' : 'Nenhuma lei com esse filtro.'}</p>
                {leis.length > 0 && <Button size="sm" variant="outline" onClick={() => { setBusca(''); setNivel('todas'); }}>Limpar filtro</Button>}
                {leis.length === 0 && podeEditar && <Button size="sm" onClick={() => setAberta('nova')}>Cadastrar a primeira lei</Button>}
              </div>
            ) : (
              <ul className="divide-y divide-border" aria-label={`${filtradas.length} ${filtradas.length === 1 ? 'lei' : 'leis'}`}>
                {filtradas.map((l) => {
                  const s = SITUACAO[l.situacao] ?? SEM_SITUACAO;
                  return (
                    <li key={l.id} className="flex flex-col gap-1.5 px-5 py-4 sm:flex-row sm:items-start sm:justify-between sm:gap-6">
                      <div className="flex min-w-0 flex-col gap-1">
                        <div className="flex flex-wrap items-center gap-2">
                          <span className="font-semibold">{l.numero}</span>
                          <Badge variant="neutral">{NIVEL[l.nivel]} · {onde(l)}</Badge>
                          <Badge variant={s.variante}>{s.rotulo}</Badge>
                          {l.publicar_site && <Badge variant="info">No site</Badge>}
                        </div>
                        {l.titulo !== l.numero && <p className="text-sm font-medium">{l.titulo}</p>}
                        {l.resumo && <p className="text-sm text-muted-foreground">{l.resumo}</p>}
                        {l.como_usar && <p className="text-sm"><span className="font-medium">Como usar: </span>{l.como_usar}</p>}
                        {l.oficial && <a href={l.oficial} target="_blank" rel="noopener noreferrer" className="text-sm text-primary hover:underline" aria-label={`Texto oficial da ${l.numero} (abre em nova aba)`}>Texto oficial / fonte</a>}
                      </div>
                      {podeEditar && (
                        <div className="flex shrink-0 gap-1">
                          {apagando === l.id ? (
                            <>
                              <Button size="sm" variant="destructive" aria-label={`Confirmar: tirar a ${l.numero} da biblioteca`} onClick={() => router.delete(`/associacoes/leis/${l.id}`, { preserveScroll: true, onFinish: () => setApagando(null) })}>Confirmar</Button>
                              <Button size="sm" variant="ghost" onClick={() => setApagando(null)}>Cancelar</Button>
                            </>
                          ) : (
                            <>
                              <Button size="sm" variant="outline" onClick={() => setAberta(l)} aria-label={`Editar a ${l.numero}`}>Editar</Button>
                              <Button size="sm" variant="ghost" onClick={() => setApagando(l.id)} aria-label={`Tirar a ${l.numero}`}>Tirar</Button>
                            </>
                          )}
                        </div>
                      )}
                    </li>
                  );
                })}
              </ul>
            )}
          </CardContent>
        </Card>
      </div>
      {aberta !== null && <Formulario lei={aberta === 'nova' ? null : aberta} cidades={cidadesDaRede} onClose={() => setAberta(null)} />}
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Leis.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
