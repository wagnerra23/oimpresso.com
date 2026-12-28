// "O que esta pessoa pode?" e "quem pode isto?". Pede ao servidor só a pergunta feita (partial reload).
import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Grid, Inline, Stack } from '@/Components/layout';
import type { Pessoa, PessoaPode, Permissao, QuemPode } from './tipos';

interface Props { pessoas: Pessoa[]; permissoes?: Permissao[]; pode?: PessoaPode; quem?: QuemPode[] }

export function QuemPodeOQue({ pessoas, permissoes, pode, quem }: Props) {
  const [pessoa, setPessoa] = useState('');
  const [permissao, setPermissao] = useState<Permissao | null>(null);
  const [busca, setBusca] = useState('');
  const [carregando, setCarregando] = useState(false);

  useEffect(() => { if (!permissoes) router.reload({ only: ['permissoes'] }); }, [permissoes]);

  const perguntar = (data: Record<string, string>, so: string) =>
    router.reload({ data, only: [so], onStart: () => setCarregando(true), onFinish: () => setCarregando(false) });

  const termo = busca.trim().toLowerCase();
  const achadas = termo.length < 2 ? [] : (permissoes ?? []).filter((x) => `${x.titulo} ${x.rotulo}`.toLowerCase().includes(termo)).slice(0, 12);

  return (
    <Grid gap={8} className="lg:grid-cols-2" data-contract="quem-pode-o-que">
      <Stack gap={3}>
        <Label htmlFor="qp-pessoa">O que esta pessoa pode?</Label>
        <Select value={pessoa} onValueChange={(v) => { setPessoa(v); perguntar({ pessoa: v }, 'pode'); }}>
          <SelectTrigger id="qp-pessoa"><SelectValue placeholder="Escolha a pessoa" /></SelectTrigger>
          <SelectContent>{pessoas.filter((x) => x.ativo).map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.nome || x.usuario}</SelectItem>)}</SelectContent>
        </Select>
        {carregando && pessoa && String(pode?.id ?? '') !== pessoa ? <Skeleton className="h-32 w-full" /> : null}
        {pode && String(pode.id) === pessoa ? (
          <Stack gap={3}>
            <Inline wrap gap={2}>{pode.funcoes.map((f) => <Badge key={f} variant="secondary">{f}</Badge>)}<span className="text-sm text-muted-foreground">{pode.lojas}</span></Inline>
            {pode.tudo ? <p className="text-sm">É administrador da empresa: pode tudo.</p> : null}
            {!pode.tudo && !pode.grupos.length ? <p className="text-sm text-muted-foreground">Entra no sistema, mas não tem nenhuma permissão.</p> : null}
            {pode.tudo ? null : (
              <dl className="divide-y divide-border">
                {pode.grupos.map((g) => (
                  <div key={g.titulo} className="py-2 text-sm"><dt className="font-medium">{g.titulo}</dt><dd className="text-muted-foreground">{g.itens.join(' · ')}</dd></div>
                ))}
              </dl>
            )}
          </Stack>
        ) : null}
      </Stack>

      <Stack gap={3}>
        <Label htmlFor="qp-busca">Quem pode isto?</Label>
        <Input id="qp-busca" value={busca} onChange={(e) => { setBusca(e.target.value); setPermissao(null); }} placeholder="Desconto, excluir venda, relatório…" />
        {termo.length >= 2 && !permissao ? (
          achadas.length ? (
            <ul className="divide-y divide-border rounded-md border">
              {achadas.map((x) => (
                <li key={x.nome}>
                  <button type="button" className="w-full px-3 py-2 text-left text-sm hover:bg-muted/50" onClick={() => { setPermissao(x); perguntar({ permissao: x.nome }, 'quem'); }}>
                    {x.rotulo} <span className="text-muted-foreground">{x.titulo}</span>
                  </button>
                </li>
              ))}
            </ul>
          ) : <p className="text-sm text-muted-foreground">{permissoes ? 'Nenhuma permissão com este nome.' : 'Carregando as permissões…'}</p>
        ) : null}
        {permissao ? (
          <Stack gap={2}>
            <p className="text-sm font-medium">{permissao.titulo}: {permissao.rotulo}</p>
            {carregando ? <Skeleton className="h-20 w-full" /> : (
              <ul className="divide-y divide-border">
                {(quem ?? []).map((x) => <Inline asChild key={x.id} justify="between" gap={3} align="stretch" className="py-2 text-sm"><li><span>{x.nome}</span><span className="text-muted-foreground">{x.por}</span></li></Inline>)}
              </ul>
            )}
          </Stack>
        ) : null}
        <div><Button asChild variant="outline" size="sm"><a href="/seguranca/permissoes.csv">Baixar quem pode o quê</a></Button></div>
      </Stack>
    </Grid>
  );
}
