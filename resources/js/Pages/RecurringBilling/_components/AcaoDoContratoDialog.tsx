// US-RB-072 — o formulário de uma ação do contrato: campos, prévia do servidor (quando a ação mexe em valor) e a recusa
// escrita no próprio diálogo. Uma peça só para todas as ações, para nenhuma ficar sem prévia ou sem mensagem de erro.

import { useState } from 'react';
import { toast } from 'sonner';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';
import BuscaDoCliente from './BuscaDoCliente';
import { chamar, type Acao, type Campo, type Valores } from './contrato';

const vazio = (v: Valores[string] | undefined) => v === null || v === undefined || v === '';

function CampoDaAcao({ campo, valor, onChange }: { campo: Campo; valor: Valores[string] | undefined; onChange: (v: Valores[string]) => void }) {
  const id = `acao-${campo.nome}`;
  if (campo.tipo === 'simnao') {
    return (
      <Inline gap={2}>
        <Checkbox id={id} checked={valor === true} onCheckedChange={(c) => onChange(c === true)} />
        <Label htmlFor={id} className="text-sm font-normal">{campo.rotulo}</Label>
      </Inline>
    );
  }
  const texto = vazio(valor) ? '' : String(valor);
  return (
    <div className="space-y-1">
      <Label htmlFor={id} className="text-xs">{campo.rotulo}{campo.obrigatorio && <span className="text-primary"> *</span>}</Label>
      {campo.tipo === 'escolha' ? (
        <Select value={texto} onValueChange={onChange}>
          <SelectTrigger variant="shadcn" id={id} className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
          <SelectContent>{campo.opcoes?.map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}</SelectContent>
        </Select>
      ) : campo.tipo === 'cliente' ? (
        <BuscaDoCliente id={id} valor={typeof valor === 'number' ? valor : null} nome={campo.escolhido ?? null} onChange={onChange} />
      ) : campo.tipo === 'dinheiro' ? (
        <NumericInputPtBR id={id} value={typeof valor === 'number' ? valor / 100 : 0} onChange={(n) => onChange(Math.round(n * 100))} />
      ) : (
        <Input
          id={id}
          type={campo.tipo === 'data' ? 'date' : campo.tipo === 'mes' ? 'month' : 'text'}
          inputMode={campo.tipo === 'numero' ? 'numeric' : campo.tipo === 'percentual' ? 'decimal' : undefined}
          value={texto}
          onChange={(e) => onChange(campo.tipo === 'numero' ? e.target.value.replace(/\D/g, '') : e.target.value)}
        />
      )}
      {campo.dica && <p className="text-xs text-muted-foreground">{campo.dica}</p>}
    </div>
  );
}

/** Percentual digitado com vírgula vira número. Campo vazio não vai, a não ser que tivesse valor: aí apaga. */
function paraEnviar(campos: Campo[], v: Valores, iniciais: Valores = {}): Valores {
  const r: Valores = {};
  for (const c of campos) {
    const valor = v[c.nome];
    if (c.quando && !c.quando(v)) continue;
    // Dinheiro zerado é campo vazio: a dica de cada um diz o que passa a valer.
    if (vazio(valor) || (c.tipo === 'dinheiro' && valor === 0)) {
      if (!vazio(iniciais[c.nome])) r[c.nome] = null;
      continue;
    }
    r[c.nome] = c.tipo === 'percentual' ? Number(String(valor).replace(',', '.')) : c.tipo === 'numero' ? Number(valor) : (valor as Valores[string]);
  }
  return r;
}

export default function AcaoDoContratoDialog({ acao, url, iniciais, onClose, onFeito }: {
  acao: Acao;
  url: string;
  iniciais?: Valores;
  onClose: () => void;
  onFeito: () => void;
}) {
  const [v, setV] = useState<Valores>(iniciais ?? {});
  const [previa, setPrevia] = useState<string[] | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [envio] = useState(novaChaveDeEnvio);
  const campos = acao.campos.filter((c) => !c.quando || c.quando(v));
  const falta = campos.some((c) => c.obrigatorio && c.tipo !== 'simnao' && (vazio(v[c.nome]) || (c.tipo === 'dinheiro' && !v[c.nome])));

  async function enviar(simular: boolean) {
    setBusy(true);
    setErro(null);
    const r = await chamar<{ previa?: string[] }>(url, { ...paraEnviar(acao.campos, v, iniciais), ...(simular ? { simular: true } : {}), ...(acao.umaVez ? { envio } : {}) });
    setBusy(false);
    if (!r.ok) {
      setErro(r.msg);
    } else if (simular) {
      setPrevia(r.dados?.previa ?? []);
    } else {
      toast.success(r.dados?.msg ?? 'Feito.');
      onFeito();
      onClose();
    }
  }

  const precisaPrevia = acao.previa && previa === null;

  return (
    <Dialog open onOpenChange={(o) => !o && !busy && onClose()}>
      {/* Formulário comprido em tela baixa: a janela rola por dentro, e Salvar nunca fica fora da tela. */}
      <DialogContent data-contract={`acao-${acao.chave}`} className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{acao.titulo}</DialogTitle>
          <DialogDescription>{acao.texto ?? 'Vale da próxima fatura em diante. As faturas que já saíram não mudam.'}</DialogDescription>
        </DialogHeader>
        <Stack asChild gap={3}>
          <form onSubmit={(e) => { e.preventDefault(); if (!falta && !busy) void enviar(precisaPrevia ?? false); }}>
            {campos.map((c) => (
              <CampoDaAcao key={c.nome} campo={c} valor={v[c.nome]} onChange={(n) => { setV({ ...v, [c.nome]: n }); setPrevia(null); }} />
            ))}
            {previa && (
              <div role="status" className="rounded-md bg-muted px-3 py-2 text-sm text-foreground">
                {previa.map((l) => <p key={l}>{l}</p>)}
              </div>
            )}
            {erro && (
              <p role="alert" className="rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-xs text-destructive-fg">{erro}</p>
            )}
            <DialogFooter>
              <Button type="button" variant="outline" disabled={busy} onClick={onClose}>Voltar</Button>
              <Button type="submit" variant={acao.perigosa ? 'destructive' : 'default'} disabled={busy || falta}>
                {busy ? 'Aguarde…' : precisaPrevia ? 'Ver como fica' : acao.confirmar}
              </Button>
            </DialogFooter>
          </form>
        </Stack>
      </DialogContent>
    </Dialog>
  );
}
