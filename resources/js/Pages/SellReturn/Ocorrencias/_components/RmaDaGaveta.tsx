// Onda 5 (2026-12-09, decisão do Luiz "rma OK") · gaveta da ocorrência: bloco "Fabricante (RMA)".
// Lista o que dos itens "Devolver" já foi ao fabricante (RMA-0001, estado e quantidade) e, se ainda
// há o que mandar, "Enviar ao fabricante": escolhe o fornecedor (os da empresa, vindos do servidor),
// as quantidades e abre o RMA (POST /vendas/devolucoes/rma). Enviar, resolver e cancelar o RMA ficam
// na tela do RMA (/vendas/devolucoes/rma).
// REGRA MESTRE: a tela só lê; quanto cabe em RMA e o estoque são conferidos no servidor.

import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { toast } from 'sonner';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { fmtQtd } from '@/Pages/Sells/_components/v3/numeros';
import { enviar } from './ocorrencia';

export interface RmaDoItem {
  id: number;
  numero: string;
  estado: string;
  rotulo: string;
  quantidade: number;
}

export interface RmaItemDaGaveta {
  id: number;
  produto: string;
  unidade: string;
  onde: string;
  quantidade: number;
  em_rma: number;
  disponivel: number;
  rmas: RmaDoItem[];
}

export interface RmaDaOcorrencia {
  itens: RmaItemDaGaveta[];
  pode_abrir: boolean;
  fornecedores: { id: number; nome: string }[];
}

const titulo = 'mb-1 text-xs font-semibold uppercase text-muted-foreground';

export function RmaDaGaveta({ ocorrenciaId, rma, onMudou }: { ocorrenciaId: number; rma: RmaDaOcorrencia; onMudou: () => void }) {
  const [abrindo, setAbrindo] = useState(false);
  const [fornecedor, setFornecedor] = useState('');
  const [quantidades, setQuantidades] = useState<Record<number, string>>({});
  const [observacao, setObservacao] = useState('');
  const [enviando, setEnviando] = useState(false);

  useEffect(() => {
    setAbrindo(false);
    setFornecedor('');
    setQuantidades({});
    setObservacao('');
  }, [ocorrenciaId]);

  const comSaldo = rma.itens.filter((i) => i.disponivel > 0);
  const qtd = (i: RmaItemDaGaveta) => {
    const bruto = quantidades[i.id];
    const n = bruto === undefined ? i.disponivel : Number(bruto.replace(',', '.'));
    return Number.isFinite(n) ? n : 0;
  };
  const pedidos = comSaldo.map((i) => ({ ocorrencia_item_id: i.id, quantidade: qtd(i) })).filter((p) => p.quantidade > 0);
  const acima = comSaldo.find((i) => qtd(i) > i.disponivel);
  const pronto = fornecedor !== '' && pedidos.length > 0 && !acima;

  const abrirRma = async () => {
    setEnviando(true);
    const r = await enviar<{ rma: { id: number; numero: string } }>('/vendas/devolucoes/rma', 'POST', {
      fornecedor_id: Number(fornecedor),
      itens: pedidos,
      observacao: observacao.trim() || null,
    });
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(r.dados?.rma ? `${r.dados.rma.numero}: ${r.mensagem}` : r.mensagem);
    setAbrindo(false);
    onMudou();
  };

  const jaFoi = rma.itens.filter((i) => i.rmas.length > 0);

  return (
    <section aria-labelledby="gav-rma" data-contract="rma">
      <h3 id="gav-rma" className={titulo}>
        Fabricante (RMA)
      </h3>
      <Stack gap={2}>
        {jaFoi.length === 0 ? (
          <span className="text-xs text-muted-foreground" data-contract="rma-vazio">
            Nada enviado ao fabricante.
          </span>
        ) : (
          <ul className="divide-y divide-[var(--border-2)]">
            {jaFoi.map((i) => (
              <li key={i.id} className="py-1" data-contract="rma-item">
                <strong className="min-w-0 break-words">{i.produto}</strong>
                {i.rmas.map((r) => (
                  <Inline key={`${i.id}-${r.id}`} gap={2} className="text-xs">
                    <Link href={`/vendas/devolucoes/rma?ver=${r.id}`} className="font-mono font-semibold">
                      {r.numero}
                    </Link>
                    <Badge variant={r.estado === 'cancelado' ? 'outline' : 'info'}>{r.rotulo}</Badge>
                    <span className="text-muted-foreground">
                      {fmtQtd(r.quantidade)} {i.unidade}
                    </span>
                  </Inline>
                ))}
              </li>
            ))}
          </ul>
        )}

        {rma.pode_abrir && !abrindo && (
          <Inline>
            <Button size="sm" variant="outline" onClick={() => setAbrindo(true)} data-contract="rma-abrir">
              Enviar ao fabricante
            </Button>
          </Inline>
        )}

        {abrindo && (
          <Stack gap={2} className="rounded-md border border-[var(--border-2)] p-3" data-contract="rma-form">
            <Stack gap={1}>
              <Label htmlFor="rma-fornecedor">Fornecedor</Label>
              {rma.fornecedores.length === 0 ? (
                <span className="text-xs text-muted-foreground" data-contract="rma-sem-fornecedor">
                  Cadastre o fabricante como fornecedor para abrir o RMA.
                </span>
              ) : (
                <Select value={fornecedor} onValueChange={setFornecedor}>
                  <SelectTrigger id="rma-fornecedor" className="h-[32px]" aria-label="Fornecedor do RMA">
                    <SelectValue placeholder="Escolha o fornecedor" />
                  </SelectTrigger>
                  <SelectContent>
                    {rma.fornecedores.map((f) => (
                      <SelectItem key={f.id} value={String(f.id)}>
                        {f.nome}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            </Stack>
            {comSaldo.map((i) => (
              <Inline key={i.id} justify="between" gap={2} data-contract="rma-qtd">
                <span className="min-w-0 break-words text-xs">
                  {i.produto} · {i.onde}
                  <span className="block text-muted-foreground">
                    até {fmtQtd(i.disponivel)} {i.unidade}
                  </span>
                </span>
                <Input
                  className="h-[32px] w-24 text-right font-mono"
                  inputMode="decimal"
                  aria-label={`Quantidade de ${i.produto} no RMA`}
                  value={quantidades[i.id] ?? String(i.disponivel)}
                  onChange={(e) => setQuantidades((x) => ({ ...x, [i.id]: e.target.value }))}
                />
              </Inline>
            ))}
            {acima && (
              <span className="text-xs text-destructive" data-contract="rma-acima">
                {acima.produto}: no máximo {fmtQtd(acima.disponivel)} {acima.unidade}.
              </span>
            )}
            <Stack gap={1}>
              <Label htmlFor="rma-obs">Observação</Label>
              <Textarea id="rma-obs" value={observacao} maxLength={1000} onChange={(e) => setObservacao(e.target.value)} placeholder="Ex.: defeito na costura, lote 123" />
            </Stack>
            <Inline gap={2}>
              <Button size="sm" disabled={enviando || !pronto} onClick={abrirRma} data-contract="rma-confirmar">
                Abrir RMA
              </Button>
              <Button size="sm" variant="ghost" onClick={() => setAbrindo(false)}>
                Voltar
              </Button>
            </Inline>
          </Stack>
        )}
      </Stack>
    </section>
  );
}
