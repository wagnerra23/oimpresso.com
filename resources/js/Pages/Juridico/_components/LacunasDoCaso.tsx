// Lacunas e próximas ações do caso do escritório (US-JURIDICO-018 · ADR 0468). Desenho:
// prototipo-ui/cowork/Wagner/prototipos/advpericia/Lacunas.dc.html. As lacunas são calculadas para o benefício
// pretendido; cada uma traz o modelo de solicitação que o advogado revisa. Registrar o pedido NÃO envia mensagem:
// fica no histórico do caso e o advogado manda pelo canal dele. Quando a prova nova é ligada como forte, a lacuna sai.
import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { fmtDataBr } from '@/Lib/datetime-br';

export interface AcaoDaLacuna {
  destinatario: string;
  rotulo: string;
  texto: string;
}

export interface LacunaCalculada {
  quesito_id: number;
  codigo: string;
  texto: string;
  situacao: 'parcial' | 'lacuna';
  provas_parciais: string[];
  acoes: AcaoDaLacuna[];
  pedidos: number;
}

export interface PedidoRegistrado {
  id: number;
  quesito_id: number;
  codigo: string;
  destinatario: string;
  registrado_em: string | null;
  atendido: boolean;
}

export interface CalculoDeLacunas {
  quesitos: number;
  fortes: number;
  completude: number | null;
  completude_com_pedidos: number | null;
  lacunas: LacunaCalculada[];
  pedidos: PedidoRegistrado[];
}

const AVISO = 'Os modelos de solicitação são rascunho para a sua revisão. Registrar o pedido não envia mensagem.';

function RevisarPedido({ casoId, lacuna, acao, onClose }: { casoId: number; lacuna: LacunaCalculada; acao: AcaoDaLacuna; onClose: () => void }) {
  const form = useForm({ quesito_id: String(lacuna.quesito_id), destinatario: acao.destinatario, texto: acao.texto });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/juridico/escritorio/casos/${casoId}/lacunas/pedidos`, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <form onSubmit={enviar}>
          <DialogHeader>
            <DialogTitle>
              Solicitação · {acao.rotulo} · {lacuna.codigo}
            </DialogTitle>
            <DialogDescription>Revise o texto. Ele fica registrado no caso; o envio é feito por você.</DialogDescription>
          </DialogHeader>
          <Stack gap={2} className="py-4">
            <Label htmlFor="lacuna-texto">Texto do pedido</Label>
            <Textarea id="lacuna-texto" rows={10} value={form.data.texto} onChange={(e) => form.setData('texto', e.target.value)} />
            {form.errors.quesito_id && <p className="text-xs text-destructive">{form.errors.quesito_id}</p>}
            {form.errors.texto && <p className="text-xs text-destructive">{form.errors.texto}</p>}
          </Stack>
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={onClose}>
              Cancelar
            </Button>
            <Button type="submit" disabled={form.processing}>
              Registrar pedido
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

export function LacunasDoCaso({ casoId, calculo }: { casoId: number; calculo: CalculoDeLacunas }) {
  const [revisando, setRevisando] = useState<{ lacuna: LacunaCalculada; acao: AcaoDaLacuna } | null>(null);
  const matriz = `/juridico/escritorio/casos/${casoId}?aba=matriz`;

  if (calculo.quesitos === 0) {
    return <EmptyState title="Sem quesitos para este benefício" description="O catálogo ainda não tem quesitos do benefício pretendido deste caso." />;
  }

  return (
    <Stack gap={4}>
      <Inline gap={2} align="center" justify="between" wrap>
        <p className="text-xs text-muted-foreground">{AVISO}</p>
        <Button variant="outline" asChild>
          <Link href={matriz}>Ver matriz</Link>
        </Button>
      </Inline>

      {calculo.lacunas.length === 0 ? (
        <EmptyState title="Nenhuma lacuna" description="Todos os quesitos do benefício têm prova forte ligada." />
      ) : (
        <Stack gap={2} asChild>
          <ul data-contract="lacunas">
            {calculo.lacunas.map((l) => (
              <li key={l.quesito_id} className="rounded-lg border border-border bg-card p-3">
                <Inline gap={2} align="center" justify="between" wrap>
                  <span className="font-medium">
                    <span className="font-mono">{l.codigo}</span> · {l.texto}
                  </span>
                  <Badge variant={l.situacao === 'lacuna' ? 'destructive' : 'warning'}>{l.situacao === 'lacuna' ? 'Lacuna' : 'Parcial'}</Badge>
                </Inline>
                <p className="mt-1 text-xs text-muted-foreground">
                  {l.situacao === 'parcial'
                    ? `Há prova parcial (${l.provas_parciais.join(', ')}), sem uma que responda o ponto de forma direta.`
                    : 'Nenhuma prova do caso responde a este ponto.'}
                  {l.pedidos > 0 && ` · ${l.pedidos} pedido(s) registrado(s).`}
                </p>
                <Inline gap={2} wrap className="mt-2">
                  {l.acoes.map((a) => (
                    <Button key={a.destinatario} size="sm" variant="outline" onClick={() => setRevisando({ lacuna: l, acao: a })}>
                      Gerar solicitação · {a.rotulo}
                    </Button>
                  ))}
                </Inline>
              </li>
            ))}
          </ul>
        </Stack>
      )}

      {calculo.completude !== null && calculo.completude_com_pedidos !== null && calculo.completude_com_pedidos > calculo.completude && (
        <div className="rounded-lg border border-border bg-card p-3" data-contract="projecao">
          <p className="text-sm font-medium">Se fechar as lacunas</p>
          <p className="text-2xl tabular-nums">
            {calculo.completude}% → {calculo.completude_com_pedidos}%
          </p>
          <p className="text-xs text-muted-foreground">Conta só os quesitos que já têm pedido registrado. É a cobertura do dossiê, não uma previsão da perícia.</p>
        </div>
      )}

      <div className="rounded-lg border border-border bg-card p-3" data-contract="pedidos">
        <p className="mb-2 text-sm font-medium">Pedidos registrados</p>
        {calculo.pedidos.length === 0 ? (
          <p className="text-xs text-muted-foreground">Nenhum pedido registrado ainda.</p>
        ) : (
          <Stack gap={1} asChild>
            <ul>
              {calculo.pedidos.map((p) => (
                <li key={p.id}>
                  <Inline gap={2} align="center" justify="between">
                    <span className="text-sm">
                      <span className="font-mono">{p.codigo}</span> · {p.destinatario}
                      {p.registrado_em && <span className="text-muted-foreground"> · {fmtDataBr(p.registrado_em)}</span>}
                    </span>
                    <Badge variant={p.atendido ? 'success' : 'outline'}>{p.atendido ? 'Atendido' : 'Aguardando'}</Badge>
                  </Inline>
                </li>
              ))}
            </ul>
          </Stack>
        )}
      </div>

      {revisando && <RevisarPedido casoId={casoId} lacuna={revisando.lacuna} acao={revisando.acao} onClose={() => setRevisando(null)} />}
    </Stack>
  );
}
