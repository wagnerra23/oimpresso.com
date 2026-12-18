// "O que ela faz sozinha" em Ajustes da tela única, na forma do protótipo jana-unica-page.jsx
// (seção `faz`, linha 593): uma linha por tipo de trabalho, com o nome à esquerda e a escolha à
// direita, e a seção recolhida diz em uma linha como está.
//
// Os degraus e os caminhos são os do motor (Forja › Motor, DegrausDeConfianca): "Eu aprovo cada um",
// "Aprovo em lote" e "Faz e me avisa". O protótipo fala em limite por valor ("Sozinha até" um valor);
// aqui o limite fica em "Mandar sem me perguntar", mais abaixo, e o texto da linha diz isso quando
// importa. O motor nunca sobe o degrau sozinho: a sugestão aparece na linha, e o dono decide.

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { brl, LoteDoTipo, type Cartao, type ChaveDoDegrau, type DegrauDoTipo } from './motor';

const ROTULO: Record<ChaveDoDegrau, string> = {
  cada_um: 'Eu aprovo cada um',
  lote: 'Aprovo em lote',
  avisa: 'Faz e me avisa',
};

/** Cartão que entra no lote: sem mensagem (ação interna) ou com a mensagem pronta e o hash. */
function entraNoLote(c: Cartao): boolean {
  return c.mensagem === null || (c.mensagem.status === 'pronto' && !!c.mensagem.hash);
}

/** A linha de baixo da seção: como está hoje, sem abrir. */
export function resumoDoQueFazSozinha(degraus: DegrauDoTipo[]): string {
  const sozinha = degraus.filter((d) => d.degrau !== 'cada_um').length;
  if (sozinha === 0) return 'Hoje ela sempre pergunta antes';
  return sozinha === 1 ? '1 tipo de trabalho sem perguntar um a um' : `${sozinha} tipos de trabalho sem perguntar um a um`;
}

export default function FazSozinha({ degraus, propostas }: { degraus: DegrauDoTipo[]; propostas: Cartao[] }) {
  const [salvando, setSalvando] = useState<string | null>(null);
  const erros = (usePage().props as { errors?: Record<string, string> }).errors ?? {};
  if (degraus.length === 0) return null;

  const mudar = (acao: string, degrau: ChaveDoDegrau) => {
    setSalvando(acao);
    router.post('/forja/motor/degraus', { acao, degrau }, { preserveScroll: true, onFinish: () => setSalvando(null) });
  };
  const agoraNao = (acao: string) => {
    setSalvando(acao);
    router.post('/forja/motor/degraus/sugestao', { acao }, { preserveScroll: true, onFinish: () => setSalvando(null) });
  };

  return (
    <details data-contract="degraus" className="border-t border-border">
      <summary className="min-h-11 cursor-pointer py-2">
        <span className="block text-[length:var(--fs-4)] font-medium">O que ela faz sozinha</span>
        <span className="block text-[length:var(--fs-3)] text-muted-foreground">{resumoDoQueFazSozinha(degraus)}</span>
      </summary>
      <ul className="divide-y divide-border pb-2">
        {degraus.map((d) => {
          const id = `faz-sozinha-${d.acao}`;
          const lote = d.degrau === 'lote' ? propostas.filter((c) => c.acao === d.acao && entraNoLote(c)) : [];
          return (
            <li key={d.acao} data-testid={`motor-degrau-${d.acao}`} className="space-y-2 py-2">
              <Inline justify="between" gap={3} wrap={false}>
                <label htmlFor={id} className="min-w-0 text-[length:var(--fs-4)]">
                  {d.rotulo}
                </label>
                {d.permitidos.length > 1 ? (
                  <Select value={d.degrau} disabled={salvando === d.acao} onValueChange={(v) => mudar(d.acao, v as ChaveDoDegrau)}>
                    <SelectTrigger id={id} className="w-44 shrink-0 text-[length:var(--fs-4)]">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {d.permitidos.map((p) => (
                        <SafeSelectItem key={p} value={p}>
                          {ROTULO[p]}
                        </SafeSelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                ) : (
                  <span id={id} className="shrink-0 text-[length:var(--fs-4)] text-muted-foreground">
                    {ROTULO[d.degrau]}
                  </span>
                )}
              </Inline>
              {d.precisa_limites && d.degrau === 'avisa' && (
                <p className="text-[length:var(--fs-3)] text-muted-foreground">
                  {d.limite_valor != null && d.min_titulos_pagos != null
                    ? `Manda sozinha só com o envio da empresa ligado, título até ${brl(d.limite_valor)} e cliente com ${d.min_titulos_pagos} ou mais títulos pagos.`
                    : 'Para ela mandar sozinha, diga antes os limites em "Mandar sem me perguntar", abaixo.'}
                </p>
              )}
              {d.sugestao && (
                <div data-testid={`motor-degrau-sugestao-${d.acao}`} className="space-y-2 rounded-[8px] bg-muted p-2">
                  <p className="text-[length:var(--fs-4)]">{d.sugestao.texto}</p>
                  <Inline gap={2} wrap>
                    <Button size="sm" className="h-auto whitespace-normal text-left" disabled={salvando === d.acao} onClick={() => mudar(d.acao, d.sugestao!.para)}>
                      Passar para "{d.sugestao.rotulo}"
                    </Button>
                    <Button size="sm" variant="ghost" disabled={salvando === d.acao} onClick={() => agoraNao(d.acao)}>
                      Agora não
                    </Button>
                  </Inline>
                </div>
              )}
              {erros.degrau && erros.acao === d.acao && (
                <p role="alert" className="text-[length:var(--fs-3)] text-destructive">
                  {erros.degrau}
                </p>
              )}
              <LoteDoTipo tipo={d} cartoes={lote} />
            </li>
          );
        })}
      </ul>
      {erros.degrau && !erros.acao && (
        <p role="alert" className="pb-2 text-[length:var(--fs-3)] text-destructive">
          {erros.degrau}
        </p>
      )}
    </details>
  );
}
