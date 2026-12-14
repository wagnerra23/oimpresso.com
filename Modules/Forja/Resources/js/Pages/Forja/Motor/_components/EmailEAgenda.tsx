// "E-mail e agenda" (onda C, US-FORJA-018): o dono conecta o Gmail e a Google Agenda ou o Outlook e o
// calendário para o gerente LER: e-mail de cliente ou fornecedor sem resposta vira cartão, e os
// compromissos de hoje entram no resumo da manhã. Só lê; nunca envia e-mail nem mexe na agenda.
// Tudo desligado até o administrador configurar e o dono clicar em Conectar. Só o dono vê esta seção:
// a prop `emailEAgenda` chega null para os outros (inclusive o superadmin).

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';

export type ProvedorDeEmail = {
  provedor: 'google' | 'microsoft';
  rotulo: string;
  produtos: string;
  configurado: boolean;
  falta_config: string | null;
  conectado: boolean;
  estado: 'ativa' | 'reconectar' | null;
  conta: string | null;
  le: string[];
  lido_em: string | null;
  problema: string | null;
};

export type EmailEAgendaDados = {
  sistema: boolean;
  aviso_compromisso: boolean;
  provedores: ProvedorDeEmail[];
};

export default function EmailEAgenda() {
  const pagina = usePage().props as { emailEAgenda?: EmailEAgendaDados | null; errors?: Record<string, string> };
  const dados = pagina.emailEAgenda ?? null;
  const erro = pagina.errors?.email_agenda ?? null;
  const [salvando, setSalvando] = useState<string | null>(null);

  if (!dados) {
    return null;
  }

  const algumConectado = dados.provedores.some((p) => p.conectado);
  const temAgenda = dados.provedores.some((p) => p.conectado && p.estado === 'ativa' && p.le.includes('agenda'));
  const fim = () => setSalvando(null);

  const conectar = (p: ProvedorDeEmail) => {
    setSalvando(p.provedor);
    router.post(`/forja/motor/email-agenda/${p.provedor}/conectar`, {}, { preserveScroll: true, onFinish: fim });
  };
  const desconectar = (p: ProvedorDeEmail) => {
    setSalvando(p.provedor);
    router.delete(`/forja/motor/email-agenda/${p.provedor}`, { preserveScroll: true, onFinish: fim });
  };
  const mudarAviso = (ligado: boolean) => {
    setSalvando('aviso');
    router.post('/forja/motor/email-agenda/aviso', { ligado }, { preserveScroll: true, onFinish: fim });
  };

  return (
    <Card id="email-e-agenda" data-contract="email-e-agenda" className="mt-4">
      <CardHeader className="pb-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="text-base">E-mail e agenda</CardTitle>
          <Badge variant={algumConectado ? 'success' : 'neutral'}>{algumConectado ? 'Conectado' : 'Desligado'}</Badge>
        </div>
      </CardHeader>
      <CardContent className="space-y-3 text-sm">
        <p className="text-muted-foreground">
          O gerente só lê: nunca envia e-mail nem cria ou muda compromisso. E-mail de cliente ou fornecedor sem resposta há
          mais de 1 dia útil vira cartão (você responde do seu e-mail), e os compromissos de hoje entram no resumo da manhã.
          Guarda só remetente, assunto e data, por 14 dias; o texto dos e-mails nunca é guardado.
        </p>

        <ul className="space-y-3">
          {dados.provedores.map((p) => (
            <li key={p.provedor} data-contract={`email-agenda-${p.provedor}`} className="space-y-1 rounded-md border p-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <p className="font-medium">{p.produtos}</p>
                  {p.conectado && p.conta && <p className="text-xs text-muted-foreground">Conta: {p.conta}</p>}
                </div>
                {p.conectado ? (
                  <div className="flex flex-wrap gap-2">
                    {p.estado === 'reconectar' && (
                      <Button size="sm" disabled={salvando !== null || !p.configurado || !dados.sistema} onClick={() => conectar(p)}>
                        Conectar de novo
                      </Button>
                    )}
                    <Button size="sm" variant="outline" disabled={salvando !== null} onClick={() => desconectar(p)}>
                      Desconectar
                    </Button>
                  </div>
                ) : (
                  <Button size="sm" disabled={salvando !== null || !p.configurado || !dados.sistema} onClick={() => conectar(p)}>
                    Conectar {p.rotulo}
                  </Button>
                )}
              </div>
              {p.conectado && p.estado === 'ativa' && (
                <p className="text-xs text-muted-foreground">
                  Lendo {p.le.join(' e ') || 'nada'}
                  {p.lido_em ? `, última leitura ${p.lido_em}` : ', primeira leitura em até 15 minutos'}.
                </p>
              )}
              {p.conectado && p.estado === 'reconectar' && (
                <div role="alert" className="flex flex-wrap items-center gap-2 text-xs font-medium text-destructive">
                  <span>O {p.rotulo} recusou o acesso. Conecte de novo para o gerente voltar a ler.</span>
                </div>
              )}
              {p.conectado && p.estado === 'ativa' && p.problema && (
                <p className="text-xs text-muted-foreground">{p.problema}</p>
              )}
              {!p.conectado && !p.configurado && p.falta_config && (
                <p className="text-xs text-muted-foreground">{p.falta_config}</p>
              )}
            </li>
          ))}
        </ul>

        {temAgenda && (
          <div className="flex items-start gap-3">
            <Switch
              id="motor-aviso-compromisso"
              variant="cowork"
              className="mt-0.5"
              checked={dados.aviso_compromisso}
              disabled={salvando !== null}
              onCheckedChange={(v) => mudarAviso(v === true)}
            />
            <Label htmlFor="motor-aviso-compromisso" className="font-normal leading-snug">
              Avisar no meu WhatsApp quando um compromisso começar na próxima hora
              <span className="block text-xs text-muted-foreground">
                Vai junto com os avisos do motor (precisa de "Avisos no meu WhatsApp" ligado), no mesmo horário do check-in.
              </span>
            </Label>
          </div>
        )}

        {!dados.sistema && (
          <p className="text-xs text-muted-foreground">A leitura do e-mail e da agenda está desligada no sistema por enquanto.</p>
        )}
        {erro && (
          <p role="alert" className="text-xs font-medium text-destructive">
            {erro}
          </p>
        )}
      </CardContent>
    </Card>
  );
}
