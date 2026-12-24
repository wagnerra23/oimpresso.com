// ArquivoDeEnvioInter.tsx — arquivo de envio (remessa) do Inter com o lote.
//
// Contrato backend: Services/Cnab/Inter/InterLoteRemessa.php (aguardando + arquivos) e InterRemessaController:
//   POST /settings/payment-gateways/{credentialId}/remessa        gera (não envia ao banco)
//   GET  /settings/payment-gateways/{credentialId}/remessa/{nome} baixa
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Card } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';

export interface RemessaInter {
  boletos: number;
  baixas: number;
  total_centavos: number;
  vencidos: number;
  arquivos: { nome: string; gerado_em: string }[];
}

const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const VISIVEIS = 3;

function oQueEspera({ boletos, baixas, total_centavos: total }: RemessaInter): string {
  if (boletos + baixas === 0) return 'Nenhum boleto esperando para ir ao banco.';
  const partes: string[] = [];
  if (boletos > 0) partes.push(`${boletos} boleto(s), ${brl.format(total / 100)}`);
  if (baixas > 0) partes.push(`${baixas} cancelamento(s)`);
  return `Esperando para ir ao banco: ${partes.join(' e ')}.`;
}

export default function ArquivoDeEnvioInter({ credentialId, remessa }: { credentialId: number; remessa: RemessaInter }) {
  const [gerando, setGerando] = useState(false);
  const [todos, setTodos] = useState(false);
  const base = `/settings/payment-gateways/${credentialId}/remessa`;
  const nada = remessa.boletos + remessa.baixas === 0;
  const arquivos = todos ? remessa.arquivos : remessa.arquivos.slice(0, VISIVEIS);

  const gerar = () => {
    router.post(base, {}, {
      preserveScroll: true,
      onStart: () => setGerando(true),
      onFinish: () => setGerando(false),
    });
  };

  return (
    <Card className="p-4" role="region" aria-label="Arquivo de envio">
      <Stack gap={4}>
        <div>
          <h2 className="text-sm font-semibold text-foreground">Arquivo de envio</h2>
          <p className="mt-1 text-sm tabular-nums text-foreground" data-contract="inter-remessa-aguardando">{oQueEspera(remessa)}</p>
          <p className="mt-1 text-xs text-muted-foreground">
            Baixe o arquivo, envie no Internet Banking do Inter e depois traga o retorno aqui embaixo. É o retorno que
            traz a linha digitável.
          </p>
          {remessa.vencidos > 0 && (
            <p className="mt-1 text-sm text-warning-fg">
              {remessa.vencidos} boleto(s) venceram antes de ir ao banco e não entram no arquivo.
            </p>
          )}
        </div>
        <Inline gap={2} wrap>
          <Button type="button" onClick={gerar} disabled={gerando || (nada && remessa.vencidos === 0)}>
            {gerando ? 'Gerando…' : 'Gerar arquivo'}
          </Button>
        </Inline>
        {arquivos.length > 0 && (
          <ul className="divide-y divide-border rounded-md border border-border text-sm" aria-label="Arquivos gerados">
            {arquivos.map((a) => (
              <li key={a.nome} className="flex items-center justify-between gap-3 px-3 py-2">
                <span className="min-w-0 truncate text-foreground">
                  {a.nome} <span className="text-xs text-muted-foreground">{new Date(a.gerado_em).toLocaleString('pt-BR')}</span>
                </span>
                <Button variant="outline" size="sm" asChild>
                  <a href={`${base}/${a.nome}`} aria-label={`Baixar ${a.nome}`}>Baixar</a>
                </Button>
              </li>
            ))}
          </ul>
        )}
        {!todos && remessa.arquivos.length > VISIVEIS && (
          <Button type="button" variant="link" size="sm" onClick={() => setTodos(true)}>Ver os anteriores</Button>
        )}
      </Stack>
    </Card>
  );
}
