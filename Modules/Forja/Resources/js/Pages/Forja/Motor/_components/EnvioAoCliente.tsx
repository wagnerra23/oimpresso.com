// Liga e desliga o envio de mensagens ao cliente (chave da empresa, ADR 0497) e cuida da
// regra de envio sem perguntar (ADR 0498). Tudo dito em palavras simples: o que liga, os
// limites que valem sempre e o que a regra permite.

import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { brl, type Envio, type RegraEnvio } from './tipos';

export default function EnvioAoCliente({ envio, regras }: { envio: Envio; regras: RegraEnvio[] }) {
  const [salvando, setSalvando] = useState(false);

  const alternar = (ligado: boolean) => {
    setSalvando(true);
    router.post('/forja/motor/envio', { ligado }, { preserveScroll: true, onFinish: () => setSalvando(false) });
  };

  return (
    <Card data-contract="envio-cliente" className="mt-4">
      <CardHeader className="pb-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="text-base">Mensagens ao cliente</CardTitle>
          <Badge variant={envio.ligado ? 'success' : 'neutral'}>{envio.ligado ? 'Ligado' : 'Desligado'}</Badge>
        </div>
      </CardHeader>
      <CardContent className="space-y-3 text-sm">
        <div className="flex items-start gap-3">
          <Switch
            id="motor-envio"
            variant="cowork"
            className="mt-0.5"
            checked={envio.empresa}
            disabled={salvando}
            onCheckedChange={(v) => alternar(v === true)}
          />
          <Label htmlFor="motor-envio" className="font-normal leading-snug">
            Mandar pelo WhatsApp a mensagem que eu aprovar
          </Label>
        </div>

        <div className="text-xs text-muted-foreground">
          <p>Ligado, a mensagem que você aprovar sai para o cliente do jeito que você viu. Vale sempre:</p>
          <ul className="mt-1 list-disc space-y-0.5 pl-5">
            <li>só em horário comercial: {envio.horario};</li>
            <li>no máximo 1 mensagem por cliente a cada {envio.intervalo_horas} horas;</li>
            <li>cliente que pediu para não receber não recebe;</li>
            <li>
              {envio.controle_percent}% dos casos ficam sem o motor, de propósito, para medir se ele ajuda de verdade;
            </li>
            <li>só estas ações mandam mensagem: {envio.acoes.map((a) => a.rotulo).join('; ')}.</li>
          </ul>
          <p className="mt-1">Desligado, nada vai para o cliente: aprovar só registra a sua decisão.</p>
        </div>

        {envio.empresa && !envio.sistema && (
          <p role="status" className="text-xs text-destructive">
            O envio está desligado no sistema. Por enquanto nada vai para o cliente, mesmo ligado aqui.
          </p>
        )}

        <RegraDeEnvio envio={envio} regras={regras} />
      </CardContent>
    </Card>
  );
}

function RegraDeEnvio({ envio, regras }: { envio: Envio; regras: RegraEnvio[] }) {
  const acoes = envio.acoes;
  const [acao, setAcao] = useState(acoes[0]?.acao ?? 'cobrar_cliente');
  const atual = regras.find((r) => r.acao === acao) ?? null;
  const [limite, setLimite] = useState(String(atual?.limite_valor ?? 500));
  const [minimo, setMinimo] = useState(String(atual?.min_titulos_pagos ?? envio.min_titulos));
  const [salvando, setSalvando] = useState(false);

  const escolher = (a: string) => {
    setAcao(a);
    const r = regras.find((x) => x.acao === a);
    setLimite(String(r?.limite_valor ?? 500));
    setMinimo(String(r?.min_titulos_pagos ?? envio.min_titulos));
  };

  const salvar = (ativo: boolean) => {
    setSalvando(true);
    router.post(
      '/forja/motor/regras-envio',
      { acao, limite_valor: Number(limite.replace(',', '.')), min_titulos_pagos: Number(minimo), ativo },
      { preserveScroll: true, onFinish: () => setSalvando(false) },
    );
  };

  const limiteNum = Number(limite.replace(',', '.'));
  const minimoNum = Number(minimo);

  return (
    <div data-contract="regra-envio" className="space-y-2 border-t border-border pt-3">
      <p className="font-medium">Mandar sem me perguntar</p>
      <p className="text-xs text-muted-foreground">
        Com a regra ligada, o motor manda sozinho a mensagem que cabe nos seus limites, sem esperar você aprovar uma por
        uma. O que passa dos limites continua esperando você aqui. Tudo fica registrado.
      </p>

      {acoes.length > 1 && (
        <div className="flex flex-wrap gap-2" role="group" aria-label="Ação da regra">
          {acoes.map((a) => (
            <Button
              key={a.acao}
              size="sm"
              // Rótulo longo quebra a linha: no painel ao lado da Jana (~320 px) ele empurrava a largura.
              className="h-auto min-h-8 whitespace-normal text-left"
              variant={acao === a.acao ? 'default' : 'outline'}
              aria-pressed={acao === a.acao}
              onClick={() => escolher(a.acao)}
            >
              {a.rotulo}
              {regras.find((r) => r.acao === a.acao && r.ativo) ? ' (ligada)' : ''}
            </Button>
          ))}
        </div>
      )}

      <div className="grid gap-3 sm:grid-cols-2">
        <div className="space-y-1">
          <Label htmlFor="motor-regra-limite">Valor máximo por título (R$)</Label>
          <Input id="motor-regra-limite" inputMode="decimal" value={limite} onChange={(e) => setLimite(e.target.value)} />
        </div>
        <div className="space-y-1">
          <Label htmlFor="motor-regra-minimo">Só clientes com pelo menos quantos títulos pagos</Label>
          <Input
            id="motor-regra-minimo"
            inputMode="numeric"
            value={minimo}
            onChange={(e) => setMinimo(e.target.value)}
          />
          <p className="text-xs text-muted-foreground">O mínimo é {envio.min_titulos}.</p>
        </div>
      </div>

      <p data-contract="regra-envio-resumo" className="text-xs">
        {Number.isFinite(limiteNum) && limiteNum > 0
          ? `O motor vai mandar sozinho só para cliente com ${Number.isFinite(minimoNum) ? minimoNum : envio.min_titulos} ou mais títulos já pagos, quando nenhum título da mensagem passar de ${brl(limiteNum)}. Só com o envio ligado, em horário comercial, 1 mensagem a cada ${envio.intervalo_horas} horas no máximo, e nunca para quem pediu para não receber ou está na sua lista de não cobrar.`
          : 'Informe o valor máximo por título.'}
      </p>

      {!envio.por_regra && (
        <p role="status" className="text-xs text-destructive">
          O envio por regra está desligado no sistema agora. Nenhuma mensagem sai sem a sua aprovação.
        </p>
      )}

      <div className="flex flex-wrap items-center gap-2">
        {atual?.ativo && <Badge variant="success">Regra ligada</Badge>}
        <Button size="sm" disabled={salvando} onClick={() => salvar(true)}>
          {atual?.ativo ? 'Salvar os limites' : 'Ligar a regra'}
        </Button>
        {atual?.ativo && (
          <Button size="sm" variant="outline" disabled={salvando} onClick={() => salvar(false)}>
            Desligar a regra
          </Button>
        )}
      </div>
      {!envio.ligado && (
        <p className="text-xs text-muted-foreground">Enquanto o envio estiver desligado, a regra não manda nada.</p>
      )}
    </div>
  );
}
