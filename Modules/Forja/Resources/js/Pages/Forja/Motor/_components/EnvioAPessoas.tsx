// Liga e desliga o envio de recados a fornecedores, funcionários e parceiros (onda B). Uma chave por
// tipo de pessoa, separada da chave do cliente; todas desligadas até o dono ligar. Ligada, só sai a
// mensagem que o dono aprovou no cartão, do jeito que ele viu, pelo WhatsApp da empresa.

import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { type EnvioPessoas } from './tipos';

export default function EnvioAPessoas({ envio, horario }: { envio: EnvioPessoas; horario: string }) {
  const [salvando, setSalvando] = useState<string | null>(null);

  const alternar = (tipo: string, ligado: boolean) => {
    setSalvando(tipo);
    router.post('/forja/motor/envio-pessoas', { tipo, ligado }, { preserveScroll: true, onFinish: () => setSalvando(null) });
  };

  return (
    <Card data-contract="envio-pessoas" className="mt-4">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Mensagens a fornecedores, funcionários e parceiros</CardTitle>
      </CardHeader>
      <CardContent>
        <Stack gap={3} className="text-sm">
          <Stack gap={2}>
            {envio.tipos.map((t) => (
              <Inline key={t.tipo} gap={3}>
                <Switch
                  id={`motor-envio-${t.tipo}`}
                  variant="cowork"
                  checked={t.ligado}
                  disabled={salvando !== null}
                  onCheckedChange={(v) => alternar(t.tipo, v === true)}
                />
                <Label htmlFor={`motor-envio-${t.tipo}`} className="font-normal leading-snug">
                  Mandar a {t.rotulo} a mensagem que eu aprovar
                </Label>
              </Inline>
            ))}
          </Stack>
          <p className="text-xs text-muted-foreground">
            Peça na conversa (ex.: "avisa o João que a OS 123 atrasou"). O cartão mostra o texto exato; você edita e aprova.
            Ligado, sai pelo WhatsApp da empresa, em {horario}. Desligado, aprovar só registra: nada sai. Vale para cada
            tipo de pessoa, separado das mensagens ao cliente.
          </p>
          {!envio.sistema && (
            <p role="status" className="text-xs text-destructive">
              O envio a estas pessoas está desligado no sistema. Por enquanto nada sai, mesmo ligado aqui.
            </p>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}
