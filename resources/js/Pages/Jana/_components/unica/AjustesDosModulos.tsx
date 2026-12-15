// Configurações dos módulos conectados à Jana (ADR 0501). O servidor só manda o que a pessoa pode
// mudar e confere tudo de novo ao salvar. O que mexe em preço, estoque ou algo que sai da empresa
// (`pedeConfirmacao`) mostra o aviso e espera o sim.

import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';

type Valor = boolean | number | string;

export type AjusteDoModulo = {
  chave: string;
  tipo: 'liga' | 'numero' | 'texto' | 'escolha';
  rotulo: string;
  valor: Valor;
  ajuda: string;
  pedeConfirmacao: boolean;
  min: number;
  max: number;
  opcoes: Record<string, string>;
};

export type ModuloNaJana = { modulo: string; nome: string; telaCompleta: string | null; ajustes: AjusteDoModulo[] };

function LinhaDoAjuste({ modulo, ajuste }: { modulo: string; ajuste: AjusteDoModulo }) {
  const [rascunho, setRascunho] = useState(String(ajuste.valor));
  // Valor que espera o sim da pessoa; null = nada esperando.
  const [esperando, setEsperando] = useState<Valor | null>(null);
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const id = `ajuste-${modulo}-${ajuste.chave}`;

  const salvar = (valor: Valor, confirmado: boolean) =>
    router.post(
      `/ia/modulos/${modulo}/ajustes/${ajuste.chave}`,
      { valor, confirmado },
      {
        preserveScroll: true,
        preserveState: true,
        only: ['modulos'],
        onStart: () => { setSalvando(true); setErro(null); },
        onSuccess: () => setEsperando(null),
        onError: (e) => { setEsperando(null); setErro(e.valor ?? 'Não deu para salvar.'); },
        onFinish: () => setSalvando(false),
      },
    );
  const mudar = (valor: Valor) => (ajuste.pedeConfirmacao ? setEsperando(valor) : salvar(valor, false));
  const digitado = ajuste.tipo === 'numero' || ajuste.tipo === 'texto';

  return (
    <li className="space-y-2 py-3">
      <Inline justify="between" gap={3} wrap>
        <Label htmlFor={id} className="min-w-0 flex-1">
          {ajuste.rotulo}
        </Label>
        {ajuste.tipo === 'liga' && (
          <Switch id={id} checked={ajuste.valor === true} disabled={salvando} onCheckedChange={mudar} />
        )}
        {ajuste.tipo === 'escolha' && (
          <Select value={String(ajuste.valor)} disabled={salvando} onValueChange={mudar}>
            <SelectTrigger id={id} className="w-44">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {Object.entries(ajuste.opcoes).map(([valor, rotulo]) => (
                <SafeSelectItem key={valor} value={valor}>
                  {rotulo}
                </SafeSelectItem>
              ))}
            </SelectContent>
          </Select>
        )}
        {digitado && (
          <Inline gap={2}>
            <Input
              id={id}
              className="w-32"
              value={rascunho}
              disabled={salvando}
              onChange={(e) => setRascunho(e.target.value)}
              {...(ajuste.tipo === 'numero' ? { type: 'number', min: ajuste.min, max: ajuste.max } : { maxLength: ajuste.max })}
            />
            <Button
              size="sm"
              variant="outline"
              aria-label={`Salvar ${ajuste.rotulo}`}
              disabled={salvando || rascunho.trim() === String(ajuste.valor)}
              onClick={() => mudar(rascunho.trim())}
            >
              Salvar
            </Button>
          </Inline>
        )}
      </Inline>
      {ajuste.ajuda && <p className="text-xs text-muted-foreground">{ajuste.ajuda}</p>}
      {esperando !== null && (
        <Inline gap={2} wrap role="group" aria-label={`Confirmar ${ajuste.rotulo}`}>
          <span className="text-xs">Confirma a mudança?</span>
          <Button size="sm" disabled={salvando} onClick={() => salvar(esperando, true)}>
            Sim, mudar
          </Button>
          <Button size="sm" variant="ghost" disabled={salvando} onClick={() => setEsperando(null)}>
            Cancelar
          </Button>
        </Inline>
      )}
      {erro && (
        <p role="alert" className="text-xs text-destructive">
          {erro}
        </p>
      )}
    </li>
  );
}

export default function AjustesDosModulos({ modulos }: { modulos: ModuloNaJana[] }) {
  if (modulos.length === 0) return null;
  return (
    <Stack gap={3} className="mt-8" data-contract="ajustes-dos-modulos">
      <h3 className="text-sm font-semibold">Módulos</h3>
      {modulos.map((m) => (
        <Card key={m.modulo}>
          <CardHeader className="pb-2">
            <Inline justify="between" gap={2}>
              <CardTitle className="text-base">{m.nome}</CardTitle>
              {m.telaCompleta && (
                <Button size="sm" variant="ghost" asChild>
                  <Link href={m.telaCompleta}>Abrir a tela completa</Link>
                </Button>
              )}
            </Inline>
          </CardHeader>
          <CardContent>
            <ul className="divide-y divide-border">
              {m.ajustes.map((a) => (
                <LinhaDoAjuste key={`${a.chave}:${String(a.valor)}`} modulo={m.modulo} ajuste={a} />
              ))}
            </ul>
          </CardContent>
        </Card>
      ))}
    </Stack>
  );
}
