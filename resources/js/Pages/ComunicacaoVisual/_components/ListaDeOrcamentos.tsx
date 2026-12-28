/** Orçamentos salvos (US-COMVIS-021 · UC-CVSAL-11): um cartão por orçamento, com cliente e busca em todos os da empresa. */
import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Search } from 'lucide-react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Inline, Stack } from '@/Components/layout';
import { AcoesDoOrcamento, type FuncoesDoOrcamento } from './AcoesDoOrcamento';
import { chamar } from './chamarDaGrafica';
import { EDITAVEIS, STATUS_LABEL, type OrcamentoResumo } from './orcamentoSalvo';

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const NA_LISTA = 20;

export function ListaDeOrcamentos({ itens, abertoId, funcoes = null }: { itens: OrcamentoResumo[]; abertoId: number | null; funcoes?: FuncoesDoOrcamento | null }) {
  const [busca, setBusca] = useState('');
  const [achados, setAchados] = useState<OrcamentoResumo[] | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const termo = busca.trim();

  // Busca de novo também quando a lista muda: aprovar ou perder um orçamento achado atualiza o cartão dele.
  useEffect(() => {
    setErro(null);
    if (termo === '') { setAchados(null); return; }
    let vale = true;
    const espera = setTimeout(() => {
      chamar('GET', `orcamentos?busca=${encodeURIComponent(termo)}`)
        .then((r) => { if (vale) setAchados(r as OrcamentoResumo[]); })
        .catch((e: Error) => { if (vale) setErro(e.message); });
    }, 300);
    return () => { vale = false; clearTimeout(espera); };
  }, [termo, itens]);

  if (itens.length === 0) {
    return <p className="text-sm text-muted-foreground">Nenhum orçamento salvo ainda. Monte as peças acima e salve.</p>;
  }
  const lista = achados ?? itens;
  return (
    <Stack gap={3}>
      <div className="relative max-w-md">
        <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
        <Input variant="shadcn" type="search" className="pl-9" maxLength={100} aria-label="Buscar orçamento por cliente ou número" placeholder="Buscar por cliente ou número" value={busca} onChange={(e) => setBusca(e.target.value)} />
      </div>
      {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
      {achados?.length === 0 && <p role="status" className="text-sm text-muted-foreground">Nenhum orçamento com “{termo}”.</p>}
      <ul className="divide-y divide-border border-y border-border">
        {lista.map((o) => <Cartao key={o.id} o={o} aberto={o.id === abertoId} funcoes={funcoes} />)}
      </ul>
      {lista.length >= NA_LISTA && <p className="text-xs text-muted-foreground">{termo === '' ? `Os ${NA_LISTA} mais novos. Para achar outro, busque pelo cliente ou pelo número.` : `Os ${NA_LISTA} mais novos com “${termo}”. Escreva mais para achar outro.`}</p>}
    </Stack>
  );
}

function Cartao({ o, aberto, funcoes }: { o: OrcamentoResumo; aberto: boolean; funcoes: FuncoesDoOrcamento | null }) {
  return (
    <li data-contract="orcamento-salvo" className="space-y-1 py-3 text-sm">
      <Inline align="start" justify="between" gap={3}>
        <Stack gap={1} className="min-w-0">
          <p className="break-words font-medium text-foreground">{o.cliente ?? <span className="font-normal text-muted-foreground">Sem cliente</span>}</p>
          <Inline wrap gap={2}>
            <span className="font-mono text-foreground">{o.numero}</span>
            <Badge variant="outline">{STATUS_LABEL[o.status] ?? o.status}</Badge>
            {o.opcao && <Badge variant="secondary">Opção: {o.opcao}</Badge>}
            {o.pela_internet && <Badge variant="info">Pela internet</Badge>}
          </Inline>
          <p className="text-muted-foreground">
            {o.data_emissao ? o.data_emissao.split('-').reverse().join('/') : 'Sem data'}, {o.itens} {o.itens === 1 ? 'peça' : 'peças'}
            {o.motivo_perda && `. Perdido: ${o.motivo_perda.toLowerCase()}`}
          </p>
        </Stack>
        <span className="shrink-0 text-base font-semibold tabular-nums text-foreground">{BRL.format(o.total)}</span>
      </Inline>
      <Inline wrap gap={1} className="-ml-3 [&_a]:min-h-9 [&_button]:min-h-9">
        {aberto ? <span className="px-3 text-xs text-muted-foreground">Aberto na calculadora</span> : (
          <Button type="button" variant="ghost" size="sm" className="text-primary" asChild><Link href={`/comunicacao-visual?orcamento=${o.id}`}>Abrir</Link></Button>
        )}
        {o.os && o.os_id != null && <Button type="button" variant="ghost" size="sm" className="text-primary" asChild><Link href={`/comunicacao-visual/ordens/${o.os_id}`}>Ver a {o.os}</Link></Button>}
        {funcoes && <AcoesDoOrcamento id={o.id} numero={o.numero} aberto={EDITAVEIS.includes(o.status)} funcoes={funcoes} combinado={o.combinado} faltam={o.faltam_aprovar} aprovaram={o.aprovaram} clienteId={o.contato_id} empenho={o.empenho_id} naTela={aberto} />}
      </Inline>
    </li>
  );
}
