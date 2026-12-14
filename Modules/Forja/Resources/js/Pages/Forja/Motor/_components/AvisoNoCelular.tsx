// "Avisos no meu WhatsApp" (US-FORJA-014): o dono liga os avisos do motor no WhatsApp dele, pelo
// canal da própria empresa, e escolhe a hora do resumo da manhã. Das 9h às 22h, um aviso a cada
// 3 horas só quando surge cartão urgente novo. Cada aviso traz um link que abre só a tela de
// aprovar e o código curto de cada cartão: responder o código aprova aquele cartão (cobrança e
// pagamento só pelo link). Desligado por padrão em cada empresa.

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Switch } from '@/Components/ui/switch';

export type AvisoCelular = {
  empresa: boolean;
  sistema: boolean;
  horas: number;
  hora?: string;
  horarios?: string[];
  problema?: string | null;
  // Falta o celular: o que o sistema já conhece do dono, para ele só confirmar (sem formulário).
  celular?: { valor: string | null; tela: string | null; confirma: boolean } | null;
};

export default function AvisoNoCelular({ aviso }: { aviso: AvisoCelular }) {
  const [salvando, setSalvando] = useState(false);
  const erro = (usePage().props as { errors?: Record<string, string> }).errors?.aviso_celular ?? null;
  const ligado = aviso.empresa && aviso.sistema;
  const horarios = aviso.horarios ?? [];
  const hora = aviso.hora ?? horarios[0] ?? '06:00';
  const celular = aviso.celular ?? null;
  const [digitado, setDigitado] = useState('');

  const confirmar = (numero: string) => {
    setSalvando(true);
    router.post(
      '/forja/motor/aviso-celular/celular',
      { celular: numero },
      { preserveScroll: true, onFinish: () => setSalvando(false) },
    );
  };

  const salvar = (dados: { ligado: boolean; hora?: string }) => {
    setSalvando(true);
    router.post(
      '/forja/motor/aviso-celular',
      { hora, ...dados },
      { preserveScroll: true, onFinish: () => setSalvando(false) },
    );
  };

  return (
    <Card data-contract="aviso-celular" className="mt-4">
      <CardHeader className="pb-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="text-base">Avisos no meu WhatsApp</CardTitle>
          <Badge variant={ligado && !aviso.problema ? 'success' : 'neutral'}>{ligado ? 'Ligado' : 'Desligado'}</Badge>
        </div>
      </CardHeader>
      <CardContent className="space-y-3 text-sm">
        <div className="flex items-start gap-3">
          <Switch
            id="motor-aviso-celular"
            variant="cowork"
            className="mt-0.5"
            checked={aviso.empresa}
            disabled={salvando}
            onCheckedChange={(v) => salvar({ ligado: v === true })}
          />
          <Label htmlFor="motor-aviso-celular" className="font-normal leading-snug">
            Avisos no meu WhatsApp
          </Label>
        </div>
        {horarios.length > 0 && (
          <div className="flex flex-wrap items-center gap-3">
            <Label htmlFor="motor-aviso-hora" className="font-normal">
              Resumo da manhã às
            </Label>
            <Select value={hora} disabled={salvando} onValueChange={(v) => salvar({ ligado: aviso.empresa, hora: v })}>
              <SelectTrigger id="motor-aviso-hora" className="w-28">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {horarios.map((h) => (
                  <SafeSelectItem key={h} value={h}>
                    {h}
                  </SafeSelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        )}
        <p className="text-xs text-muted-foreground">
          O resumo chega na hora escolhida com o que precisa de você primeiro. Das 9h às 22h, você recebe um aviso a
          cada 3 horas só quando surgir algo urgente, sem repetir o mesmo cartão. O link abre só a tela de aprovar, vale
          por {aviso.horas} horas e só funciona para você. Cada cartão traz um código curto: responda o código no
          WhatsApp para aprovar aquele cartão, ou "desfaz" e o código para desfazer nos primeiros minutos. O código vale
          uma vez e por pouco tempo. Cobrança e pagamento só se aprovam pelo link. Escreva "resumo" para receber o
          resumo do dia, ou faça uma pergunta.
        </p>
        {celular && celular.confirma && celular.valor && (
          <div data-contract="aviso-celular-confirmar" className="flex flex-wrap items-center gap-3">
            <span>
              Seu celular: <strong>{celular.tela ?? celular.valor}</strong>
            </span>
            <Button size="sm" disabled={salvando} onClick={() => confirmar(celular.valor ?? '')}>
              Confirmar
            </Button>
          </div>
        )}
        {celular && celular.confirma && !celular.valor && (
          <div data-contract="aviso-celular-confirmar" className="flex flex-wrap items-end gap-3">
            <div className="space-y-1">
              <Label htmlFor="motor-aviso-celular-numero" className="font-normal">
                Seu celular com DDD
              </Label>
              <Input
                id="motor-aviso-celular-numero"
                type="tel"
                inputMode="tel"
                autoComplete="tel"
                className="w-48"
                value={digitado}
                onChange={(e) => setDigitado(e.target.value)}
              />
            </div>
            <Button size="sm" disabled={salvando || digitado.trim() === ''} onClick={() => confirmar(digitado)}>
              Confirmar
            </Button>
          </div>
        )}
        {celular && !celular.confirma && (
          <p className="text-xs text-muted-foreground">Só o dono cadastrado na empresa confirma o celular dele.</p>
        )}
        {(erro ?? aviso.problema) && (
          <p role="alert" className="text-xs font-medium text-destructive">
            {erro ?? `Nada vai sair ainda: ${aviso.problema}.`}
          </p>
        )}
        {aviso.empresa && !aviso.sistema && (
          <p className="text-xs text-muted-foreground">
            Ligado na sua empresa, mas os avisos estão desligados no sistema: por enquanto nada é mandado.
          </p>
        )}
      </CardContent>
    </Card>
  );
}
