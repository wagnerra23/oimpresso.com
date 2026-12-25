// @memcofre
//   tela: /compras/{id}/conferencia
//   module: Compras (US-COM-034)
//   tipo: FORM
//   rules: o que falta ou tem defeito vira devolução ao fornecedor · na conferência cega a quantidade não vem do servidor
//   adrs: 0093, 0104

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { FieldError } from '@/Components/ui/field-state';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState, type ReactNode } from 'react';

interface Linha {
  id: number;
  produto: string;
  sku: string;
  unidade: string;
  lote: string | null;
  quantidade: number | null;
  conferida: { resultado: 'aprovado' | 'reprovado' | 'parcial'; boa: number; fora: number; motivo: string | null } | null;
}

export interface ConferenciaPageProps {
  compra: { id: number; ref: string; fornecedor: string; recebida: boolean };
  cega: boolean;
  linhas: Linha[];
}

const quantidade = (v: number) => v.toLocaleString('pt-BR', { maximumFractionDigits: 4 });
const RESULTADO = { aprovado: { texto: 'Tudo certo', tom: 'success' }, parcial: { texto: 'Parte voltou', tom: 'warning' }, reprovado: { texto: 'Voltou tudo', tom: 'danger' } } as const;

function Conferencia({ compra, cega, linhas }: ConferenciaPageProps) {
  const aConferir = linhas.filter((l) => l.conferida === null);
  // Sem conferência cega a quantidade da compra já vem digitada; na cega o campo começa vazio de propósito.
  const [valores, setValores] = useState<Record<number, { boa: number | null; defeito: number; motivo: string }>>(
    () => Object.fromEntries(aConferir.map((l) => [l.id, { boa: l.quantidade, defeito: 0, motivo: '' }]))
  );
  const [erros, setErros] = useState<Record<string, string>>({});
  const [confirmando, setConfirmando] = useState(false);
  const [indo, setIndo] = useState(false);
  const mudar = (id: number, v: Partial<{ boa: number; defeito: number; motivo: string }>) => {
    setConfirmando(false);
    setValores((atuais) => ({ ...atuais, [id]: { ...atuais[id]!, ...v } }));
  };

  const gravar = () => {
    router.post(`/compras/${compra.id}/conferencia`, {
      linhas: aConferir.map((l) => ({ id: l.id, boa: valores[l.id]!.boa ?? 0, defeito: valores[l.id]!.defeito, motivo: valores[l.id]!.motivo })),
    }, {
      preserveScroll: true,
      onStart: () => setIndo(true),
      onFinish: () => {
        setIndo(false);
        setConfirmando(false);
      },
      onSuccess: () => setErros({}),
      onError: setErros,
    });
  };
  const semDigitar = aConferir.filter((l) => valores[l.id]!.boa === null).length;

  return (
    <div>
      <PageHeader
        leading={<Icon name="package-check" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
        title="Conferir mercadoria"
        subtitle={`Compra ${compra.ref}, ${compra.fornecedor}`}
        actions={
          <Button type="button" variant="outline" size="sm" onClick={() => router.visit(`/purchases/${compra.id}`)}>
            <ArrowLeft className="mr-1 h-4 w-4" /> Voltar para a compra
          </Button>
        }
      />
      <Card className="mx-6 mb-8 mt-4 py-0" data-contract="conferencia">
        <CardContent className="p-4">
          <Stack asChild>
            <form onSubmit={(e) => { e.preventDefault(); if (aConferir.length > 0 && compra.recebida) setConfirmando(true); }}>
            {!compra.recebida && <p role="alert" className="text-sm text-destructive">Esta compra ainda não está como recebida. Marque como recebida para conferir.</p>}
            <ul className="divide-y divide-border">
              {linhas.map((l) => (
                <li key={l.id} className="py-3">
                  <Inline className="justify-between">
                    <span className="text-sm font-medium">
                      {l.produto}
                      <span className="block text-xs font-normal text-muted-foreground">{l.sku}{l.lote && ` · lote ${l.lote}`}{l.quantidade !== null && ` · ${quantidade(l.quantidade)} ${l.unidade} na compra`}</span>
                    </span>
                    {l.conferida && <Badge variant={RESULTADO[l.conferida.resultado].tom} dot>{RESULTADO[l.conferida.resultado].texto}</Badge>}
                  </Inline>
                  {l.conferida ? (
                    <p className="mt-1 text-sm text-muted-foreground">{quantidade(l.conferida.boa)} {l.unidade} ficaram no estoque{l.conferida.motivo && `; ${l.conferida.motivo}`}.</p>
                  ) : (
                    <Inline className="mt-2" gap={3} align="start" wrap>
                      <div>
                        <Label htmlFor={`boa-${l.id}`}>Chegou bom</Label>
                        <div className="w-32 shrink-0"><NumericInputPtBR id={`boa-${l.id}`} className="mt-1 text-right" precision={4} value={valores[l.id]!.boa ?? 0} onChange={(v) => mudar(l.id, { boa: v })} /></div>
                      </div>
                      <div>
                        <Label htmlFor={`def-${l.id}`}>Com defeito</Label>
                        <div className="w-32 shrink-0"><NumericInputPtBR id={`def-${l.id}`} className="mt-1 text-right" precision={4} value={valores[l.id]!.defeito} onChange={(v) => mudar(l.id, { defeito: v })} /></div>
                      </div>
                      {valores[l.id]!.defeito > 0 && (
                        <div className="min-w-48 flex-1">
                          <Label htmlFor={`mot-${l.id}`}>Qual defeito</Label>
                          <Input id={`mot-${l.id}`} className="mt-1" maxLength={150} value={valores[l.id]!.motivo} onChange={(e) => mudar(l.id, { motivo: e.target.value })} />
                        </div>
                      )}
                    </Inline>
                  )}
                </li>
              ))}
            </ul>
            {Object.values(erros).map((e) => <FieldError key={e}>{e}</FieldError>)}
            {aConferir.length > 0 && compra.recebida && (
              <Inline className="flex-wrap">
                {!confirmando ? (
                  <Button type="submit" size="sm">Terminar conferência</Button>
                ) : (
                  <>
                    <span className="text-sm">
                      {cega && semDigitar > 0 && `${semDigitar === 1 ? '1 produto ficou' : `${semDigitar} produtos ficaram`} sem quantidade e ${semDigitar === 1 ? 'conta' : 'contam'} como não recebido. `}
                      O que faltou ou veio com defeito sai do estoque e vira devolução ao fornecedor. Gravar?
                    </span>
                    <Button type="button" size="sm" disabled={indo} onClick={gravar}>Gravar</Button>
                    <Button type="button" size="sm" variant="ghost" onClick={() => setConfirmando(false)}>Voltar</Button>
                  </>
                )}
              </Inline>
            )}
            </form>
          </Stack>
        </CardContent>
      </Card>
    </div>
  );
}

Conferencia.layout = (page: ReactNode) => (
  <AppShellV2 title="Conferir mercadoria" breadcrumbItems={[{ label: 'Compras', href: '/purchases' }, { label: 'Conferir mercadoria' }]}>{page}</AppShellV2>
);

export default Conferencia;
