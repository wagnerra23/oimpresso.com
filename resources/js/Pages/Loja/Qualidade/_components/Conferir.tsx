// Uma compra aberta: quantas peças olhar, quantas vieram com defeito e o que volta para o fornecedor.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import ConfirmarAcao from '@/Components/shared/ConfirmarAcao';
import { Inline, Stack, Text } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { corpo, inicial, problema, reprovaOLote, voltam, type LinhaParaOlhar, type Visto } from './resultado';

const num = (v: number) => v.toLocaleString('pt-BR');
const FEITA = { aprovado: ['success', 'Aprovada'], reprovado: ['danger', 'Lote reprovado'], parcial: ['warning', 'Só os defeitos'] } as const;

export function Conferir({ compra, percentual }: { compra: { id: number; ref: string; fornecedor: string; linhas: LinhaParaOlhar[] }; percentual: number }) {
  const [vistos, setVistos] = useState<Record<number, Visto>>({});
  const [aceita, setAceita] = useState(0);
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const [confirma, setConfirma] = useState(false);
  const abertas = compra.linhas.filter((l) => !l.feita);
  const de = (l: LinhaParaOlhar) => vistos[l.id] ?? inicial(l);
  const muda = (l: LinhaParaOlhar, m: Partial<Visto>) => setVistos((s) => ({ ...s, [l.id]: { ...de(l), ...m } }));
  const erro = abertas.map((l) => problema(l, de(l))).find((x) => x !== null) ?? null;
  const total = abertas.reduce((s, l) => s + voltam(l, de(l), aceita), 0);

  async function gravar() {
    setConfirma(false); setOcupado(true);
    const r = await enviarJson<{ devolucao_id: number | null }>(`/loja/qualidade/${compra.id}`, corpo(compra.linhas, vistos, aceita));
    setOcupado(false);
    setAviso({ ok: r.ok, texto: r.ok ? (r.dados.devolucao_id ? `Conferência gravada. ${num(total)} peças saíram do estoque e estão na devolução ao fornecedor.` : 'Conferência gravada: tudo aprovado.') : Object.values(r.erros)[0] ?? '' });
    if (r.ok) router.reload();
  }

  return (
    <Stack gap={4} align="stretch">
      <Inline wrap justify="between" gap={3}>
        <Text weight="medium">{compra.fornecedor} · {compra.ref}</Text>
        <Button variant="ghost" size="sm" onClick={() => router.get('/loja/qualidade')}>Voltar às compras</Button>
      </Inline>
      {aviso && (
        <Inline wrap justify="between" className="rounded-md border p-3 text-sm" role={aviso.ok ? 'status' : 'alert'}>
          <span>{aviso.texto}</span>{aviso.ok && <a className="underline" href="/purchase-return">Abrir as devoluções</a>}
        </Inline>
      )}
      {abertas.length > 0 && (
        <Inline wrap gap={2}>
          <Text size="sm">Olhe {num(percentual)}% de cada linha, ao menos uma peça. Reprove o lote quando achar mais de</Text>
          <div className="w-16"><NumericInputPtBR aria-label="Defeitos aceitos na amostra" precision={0} value={aceita} onChange={(n) => setAceita(Math.max(0, n))} /></div>
          <Text size="sm">com defeito na amostra.</Text>
        </Inline>
      )}
      <ul className="divide-y divide-border rounded-lg border px-3">
        {compra.linhas.map((l) => {
          const v = de(l);
          return (
            <li key={l.id} className="py-3">
              <Stack gap={2} align="stretch">
                <Inline wrap justify="between" gap={2}>
                  <Text size="sm" weight="medium">{l.nome}</Text>
                  {l.feita
                    ? <Inline gap={2}><Badge variant={FEITA[l.feita.resultado][0]}>{FEITA[l.feita.resultado][1]}</Badge><Text size="xs" tone="muted">{l.feita.amostra ? `olhou ${num(l.feita.amostra)} de ${num(l.entrou)}` : `${num(l.entrou)} peças`}{l.feita.reprovadas > 0 ? `, voltam ${num(l.feita.reprovadas)}` : ''}{l.feita.motivo ? ` · ${l.feita.motivo}` : ''}</Text></Inline>
                    : <Text size="xs" tone="muted">Chegaram {num(l.entrou)}{l.na_loja < l.entrou ? `, ${num(l.entrou - l.na_loja)} já saíram` : ''}</Text>}
                </Inline>
                {!l.feita && (
                  <Inline wrap gap={2}>
                    <Label htmlFor={`q-a-${l.id}`}>Olhei</Label><div className="w-16"><NumericInputPtBR id={`q-a-${l.id}`} aria-label={`Olhei de ${l.nome}`} precision={0} value={v.amostra} onChange={(n) => muda(l, { amostra: n })} /></div>
                    <Label htmlFor={`q-d-${l.id}`}>Com defeito</Label><div className="w-16"><NumericInputPtBR id={`q-d-${l.id}`} aria-label={`Com defeito de ${l.nome}`} precision={0} value={v.defeitos} onChange={(n) => muda(l, { defeitos: Math.max(0, n) })} /></div>
                    {v.defeitos > 0 && <div className="w-56"><Input aria-label={`Qual defeito de ${l.nome}`} maxLength={255} placeholder="Qual defeito" value={v.motivo} onChange={(e) => muda(l, { motivo: e.target.value })} /></div>}
                    {v.defeitos > 0 && <Label className="font-normal"><Checkbox checked={reprovaOLote(v, aceita)} onCheckedChange={(x) => muda(l, { lote: x === true })} /> Devolver o lote inteiro ({num(l.na_loja)})</Label>}
                  </Inline>
                )}
              </Stack>
            </li>
          );
        })}
      </ul>
      {abertas.length > 0 && (
        <Inline wrap gap={3}>
          <Button disabled={ocupado || erro !== null} onClick={() => (total > 0 ? setConfirma(true) : void gravar())}>{ocupado ? 'Gravando…' : total > 0 ? `Gravar e devolver ${num(total)} peças` : 'Gravar: tudo aprovado'}</Button>
          {erro && <Text size="sm" tone="muted" role="status">{erro}</Text>}
        </Inline>
      )}
      <ConfirmarAcao onFechar={() => setConfirma(false)} pedido={confirma ? {
        titulo: `Devolver ${num(total)} peças ao fornecedor?`, descricao: 'Elas saem do estoque agora e entram na devolução desta compra. Cada linha é conferida uma vez só.', rotuloConfirmar: 'Gravar e devolver', onConfirmar: () => { void gravar(); },
      } : null} />
    </Stack>
  );
}
