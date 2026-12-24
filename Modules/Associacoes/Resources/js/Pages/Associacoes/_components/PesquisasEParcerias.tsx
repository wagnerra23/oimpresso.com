// Pesquisas da associação (US-ASSOC-045) e parcerias para o gabinete (US-ASSOC-011), na tela de Relatórios.
// Pesquisa: a associação abre uma pergunta e vê SÓ os totais, e só com 5 ou mais respostas (abaixo disso,
// nem o número de respostas aparece). Parceria: números do projeto da Captação (atividades, presenças,
// metas) e um link assinado para o gabinete abrir sem login. Nunca nome de associado.
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Copy, Plus, X } from 'lucide-react';
import { Inline, Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { ErroDaAcao } from './ErroDaAcao';
import { useAcao } from './useAcao';
import DeferredComErro from '@/Components/shared/DeferredComErro';

export interface PesquisaResultado {
  id: number; pergunta: string; aberta: boolean; aberta_ate: string | null; liberada: boolean;
  respostas: number | null; totais: { opcao: string; total: number }[] | null;
}
export interface Parceria { id: number; projeto: string; atividades: number; presentes: number; metas: { item: number; atividades: number; presentes: number }[]; ultima: string | null }

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

function NovaPesquisa() {
  const form = useForm<{ pergunta: string; opcoes: string[]; aberta_ate: string }>({ pergunta: '', opcoes: ['', ''], aberta_ate: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, opcoes: d.opcoes.map((o) => o.trim()).filter(Boolean), aberta_ate: d.aberta_ate || null }));
    form.post('/associacoes/relatorios/pesquisas', { preserveScroll: true, onSuccess: () => form.reset() });
  };
  const erros = form.errors as Record<string, string | undefined>;
  return (
    <form onSubmit={enviar}>
      <Stack gap={3}>
        <Stack gap={1}>
          <Label htmlFor="pesq-pergunta">Pergunta</Label>
          <Input id="pesq-pergunta" maxLength={255} aria-invalid={erros.pergunta ? true : undefined} aria-describedby={erros.pergunta ? 'pesq-pergunta-erro' : undefined} value={form.data.pergunta} onChange={(e) => form.setData('pergunta', e.target.value)} placeholder="Ex.: Qual o melhor dia para o encontro?" />
          {erros.pergunta && <Text size="xs" tone="destructive" id="pesq-pergunta-erro" role="alert">{erros.pergunta}</Text>}
        </Stack>
        {form.data.opcoes.map((o, i) => (
          <Inline key={i} gap={2}>
            <Input aria-label={`Resposta ${i + 1}`} maxLength={80} value={o} onChange={(e) => form.setData('opcoes', form.data.opcoes.map((x, j) => (j === i ? e.target.value : x)))} placeholder={`Resposta ${i + 1}`} />
            {form.data.opcoes.length > 2 && (
              <Button type="button" variant="ghost" size="icon" aria-label={`Tirar a resposta ${i + 1}`} onClick={() => form.setData('opcoes', form.data.opcoes.filter((_, j) => j !== i))}><X className="size-4" /></Button>
            )}
          </Inline>
        ))}
        {(erros.opcoes || erros['opcoes.0']) && <Text size="xs" tone="destructive" role="alert">{erros.opcoes ?? erros['opcoes.0']}</Text>}
        {(erros.associacao_id || erros.aberta_ate) && <Text size="xs" tone="destructive" role="alert">{erros.associacao_id ?? erros.aberta_ate}</Text>}
        <Inline gap={2} wrap>
          {form.data.opcoes.length < 6 && (
            <Button type="button" variant="outline" size="sm" onClick={() => form.setData('opcoes', [...form.data.opcoes, ''])}><Plus className="size-4" />Mais uma resposta</Button>
          )}
          <Label htmlFor="pesq-ate" className="text-xs text-muted-foreground">Aberta até (opcional)</Label>
          <Input id="pesq-ate" type="date" className="w-auto" value={form.data.aberta_ate} onChange={(e) => form.setData('aberta_ate', e.target.value)} />
        </Inline>
        <Button type="submit" className="self-start" disabled={form.processing}>Abrir pesquisa</Button>
      </Stack>
    </form>
  );
}

function Resultado({ p, podeEditar }: { p: PesquisaResultado; podeEditar: boolean }) {
  const { erro, fecharErro, ocupado, enviar } = useAcao();
  return (
    <li className="border-t border-border py-3" data-pesquisa={p.id}>
      <Stack gap={2}>
        <Inline justify="between" gap={2} wrap>
          <Text weight="semibold">{p.pergunta}</Text>
          <Badge variant={p.aberta ? 'info' : 'neutral'}>{p.aberta ? 'Aberta' : 'Encerrada'}</Badge>
        </Inline>
        {p.liberada && p.totais ? (
          <ul className="text-sm">
            {p.totais.map((t) => (
              <li key={t.opcao}><Inline justify="between"><span>{t.opcao}</span><span className="tabular-nums">{t.total}</span></Inline></li>
            ))}
            <li className="text-xs text-muted-foreground">{p.respostas} respostas, sem nome</li>
          </ul>
        ) : (
          <Text size="sm" tone="muted">Os totais aparecem quando houver 5 respostas ou mais.</Text>
        )}
        {podeEditar && p.aberta && (
          <Button variant="ghost" size="sm" className="self-start" disabled={ocupado} aria-label={`Encerrar a pesquisa: ${p.pergunta}`} onClick={() => enviar(`/associacoes/relatorios/pesquisas/${p.id}/encerrar`)}>Encerrar</Button>
        )}
        <ErroDaAcao mensagem={erro} onFechar={fecharErro} />
      </Stack>
    </li>
  );
}

function LinkDaParceria({ id }: { id: number }) {
  const [url, setUrl] = useState<string | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [aviso, setAviso] = useState('');
  const gerar = async () => {
    setErro(null);
    // Sem rede o fetch rejeita: cai no mesmo aviso, em vez de o botão não responder.
    const res = await fetch(`/associacoes/relatorios/parcerias/${id}/link`, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' } }).catch(() => null);
    const j = (await res?.json().catch(() => ({})) ?? {}) as { url?: string };
    if (res?.ok && j.url) setUrl(j.url); else setErro('Não foi possível gerar o link agora.');
  };
  const copiar = () => {
    if (!url) return;
    if (!navigator.clipboard) { setAviso('Não deu para copiar. Selecione o link e copie à mão.'); return; }
    navigator.clipboard.writeText(url).then(
      () => setAviso('Link copiado.'),
      () => setAviso('Não deu para copiar. Selecione o link e copie à mão.'),
    );
  };
  if (url) {
    return (
      <Stack gap={1}><Inline gap={2}>
        <Input readOnly value={url} aria-label="Link do painel para o gabinete" onFocus={(e) => e.currentTarget.select()} />
        <Button type="button" variant="outline" size="icon" aria-label="Copiar o link" onClick={copiar}><Copy className="size-4" /></Button>
      </Inline><Text size="xs" tone="muted" role="status" aria-live="polite">{aviso}</Text></Stack>
    );
  }
  return (
    <Stack gap={1}>
      <Button type="button" variant="outline" size="sm" className="self-start" onClick={gerar}>Link para o gabinete</Button>
      {erro && <Text size="xs" tone="destructive" role="alert">{erro}</Text>}
    </Stack>
  );
}

export default function PesquisasEParcerias({ pesquisas, parcerias, podeEditar }: { pesquisas?: PesquisaResultado[]; parcerias?: Parceria[]; podeEditar: boolean }) {
  return (
    <Stack gap={4} className="px-4 pb-4">
      <Card className="p-4" data-contract="pesquisas">
        <Stack gap={3}>
          <Stack gap={0}>
            <Text weight="semibold">Pesquisa com os associados</Text>
            <Text size="xs" tone="muted">Responder é opcional e cada um pode retirar a resposta. Vocês veem só totais, e só com 5 respostas ou mais.</Text>
          </Stack>
          {podeEditar && <NovaPesquisa />}
          <DeferredComErro data="pesquisas" titulo="Não foi possível carregar as pesquisas." fallback={<Skeleton className="h-20 w-full" />}>
            {(pesquisas ?? []).length === 0
              ? <Text size="sm" tone="muted">Nenhuma pesquisa ainda.</Text>
              : <ul>{(pesquisas ?? []).map((p) => <Resultado key={p.id} p={p} podeEditar={podeEditar} />)}</ul>}
          </DeferredComErro>
        </Stack>
      </Card>
      <Card className="p-4" data-contract="parcerias">
        <Stack gap={3}>
          <Stack gap={0}>
            <Text weight="semibold">Parcerias para o gabinete</Text>
            <Text size="xs" tone="muted">Números dos projetos da Captação com atividade: atividades, presenças e metas do plano de trabalho. Sem nome de associado.</Text>
          </Stack>
          <DeferredComErro data="parcerias" titulo="Não foi possível carregar as parcerias." fallback={<Skeleton className="h-20 w-full" />}>
            {(parcerias ?? []).length === 0
              ? <Text size="sm" tone="muted">Ligue atividades a um projeto da Captação para a parceria aparecer aqui.</Text>
              : (
                <ul>
                  {(parcerias ?? []).map((p) => (
                    <li key={p.id} className="border-t border-border py-3" data-parceria={p.id}>
                      <Stack gap={2}>
                        <Text weight="semibold">{p.projeto}</Text>
                        <Text size="sm" tone="muted">{p.atividades} atividades · {p.presentes} presenças · {p.metas.length} metas com atividade</Text>
                        {podeEditar && <LinkDaParceria id={p.id} />}
                      </Stack>
                    </li>
                  ))}
                </ul>
              )}
          </DeferredComErro>
        </Stack>
      </Card>
    </Stack>
  );
}
