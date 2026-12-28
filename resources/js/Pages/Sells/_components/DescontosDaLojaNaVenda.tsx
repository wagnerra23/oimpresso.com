// Leve N pague M e cupom no resumo da venda (UC-VLOJ-200 a 214). Ver descontosDaLoja.ts.
import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import type { ContaDaLoja, DescontosDaLojaProps } from './descontosDaLoja';

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

/** Campo do cupom: digita, aplica, tira. */
export function CampoDoCupom({ props, codigo, conta, calculando, finalizada, onChange }: {
  props: DescontosDaLojaProps; codigo: string; conta: ContaDaLoja; calculando: boolean;
  /** Orçamento e rascunho não gastam cupom. */
  finalizada: boolean;
  onChange: (codigo: string) => void;
}) {
  const [texto, setTexto] = useState(codigo);
  if (!props.cupom) return null;
  const cupom = conta.cupom;
  const aplicado = codigo !== '';
  return (
    <Stack gap={1} align="stretch" data-testid="campo-cupom">
      <Label htmlFor="cupom_codigo">Cupom de desconto</Label>
      <Inline gap={2} wrap>
        <Input
          id="cupom_codigo" className="w-48 uppercase" autoComplete="off" maxLength={40} placeholder="Código do cupom"
          value={aplicado ? codigo : texto} readOnly={aplicado}
          onChange={(e) => setTexto(e.target.value.toUpperCase())}
          onKeyDown={(e) => {
            if (e.key === 'Enter' && !e.ctrlKey && !e.metaKey) { e.preventDefault(); if (!aplicado && texto.trim()) onChange(texto.trim()); }
          }}
        />
        {aplicado
          ? <Button type="button" variant="outline" size="sm" onClick={() => { onChange(''); setTexto(''); }}>Tirar cupom</Button>
          : <Button type="button" variant="outline" size="sm" disabled={!texto.trim()} onClick={() => onChange(texto.trim())}>Aplicar</Button>}
      </Inline>
      <p role="status" className={'text-xs ' + (aplicado && cupom && !cupom.ok ? 'text-destructive' : 'text-muted-foreground')}>
        {!aplicado ? 'O uso só é gasto quando a venda é salva.'
          : !finalizada ? 'O cupom só vale na venda finalizada. Tire o cupom para salvar assim.'
            : calculando || !cupom ? 'Conferindo o cupom…'
              : !cupom.ok ? cupom.mensagem
                : cupom.desconto < cupom.valor_cheio
                  ? `O cupom vale ${brl(cupom.valor_cheio)}. As peças em promoção já descontaram uma parte: entram mais ${brl(cupom.desconto)}.`
                  : `Cupom aplicado: ${brl(cupom.desconto)} de desconto.`}
      </p>
    </Stack>
  );
}

/** Linhas do total: uma por campanha e a do cupom. */
export function LinhasDosDescontosDaLoja({ conta, erro }: { conta: ContaDaLoja; erro: boolean }) {
  return (
    <>
      {conta.leve_pague.campanhas.map((c) => (
        <Inline key={c.id} gap={2} justify="between" className="text-muted-foreground" data-testid="linha-leve-pague">
          <span>{c.nome} (leve {c.leva}, pague {c.paga}): {c.gratis} {c.gratis === 1 ? 'peça sai' : 'peças saem'} de graça</span>
          <span className="tabular-nums">- {brl(c.desconto)}</span>
        </Inline>
      ))}
      {conta.cupom?.ok && conta.cupom.desconto > 0 && (
        <Inline gap={2} justify="between" className="text-muted-foreground" data-testid="linha-cupom">
          <span>Cupom {conta.cupom.codigo}</span>
          <span className="tabular-nums">- {brl(conta.cupom.desconto)}</span>
        </Inline>
      )}
      {erro && <p role="alert" className="text-xs text-destructive">Não deu para calcular os descontos da loja. Confira a internet e mude a quantidade de um item para tentar de novo.</p>}
    </>
  );
}
