// SheetRemessaRetorno.tsx — gaveta "Remessa/Retorno" (UC-COB-16).
//
// Até 2026-12-11 esta gaveta listava 3 arquivos INVENTADOS ("REM_C6_…") e tinha 3 botões que
// não faziam nada ("Gerar remessa do dia", "Importar arquivo retorno", baixar). Virou pergunta
// de suporte: a pessoa clicava e nada acontecia. Agora ela só explica e leva às páginas reais:
//   - retorno: GET /settings/payment-gateways/{credentialId}/cnab-retorno (uma por conta por arquivo)
//   - gateways: GET /settings/payment-gateways
// A remessa de um boleto por arquivo nasce na emissão (GET /settings/payment-gateways/cobrancas/{id}/remessa);
// só o Inter por arquivo junta o lote num arquivo só, e o botão fica na página do retorno dele.
import { useEffect } from 'react';
import { X, Upload, Settings, ArrowRight } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { DRIVERS } from '../_lib/cobranca-shared';
import { ehInterPorArquivo, ehPorArquivo, type CredencialGateway } from '../_lib/cobranca-textos';


interface Props {
  gateways?: CredencialGateway[];
  onClose: () => void;
}


export default function SheetRemessaRetorno({ gateways = [], onClose }: Props) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [onClose]);

  const porArquivo = gateways.filter(ehPorArquivo);

  return (
    <div className="fixed inset-0 z-30 flex justify-end" onClick={onClose} role="dialog" aria-modal="true" aria-label="Remessa e retorno">
      <div className="absolute inset-0 bg-black/30" />
      <div className="relative w-full max-w-[560px] bg-card h-full shadow-xl border-l border-border flex flex-col" onClick={e => e.stopPropagation()}>
        <div className="px-5 py-3 border-b border-border flex items-center gap-2">
          <div className="flex-1">
            <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium">Remessa e retorno</div>
            <div className="text-[15px] font-semibold mt-0.5">Arquivos trocados com o banco</div>
          </div>
          <button onClick={onClose} className="w-7 h-7 rounded hover:bg-muted inline-grid place-items-center text-muted-foreground" aria-label="Fechar (Esc)">
            <X className="h-3.5 w-3.5" />
          </button>
        </div>

        <div className="flex-1 overflow-auto px-5 py-4 space-y-4 text-[12.5px] text-foreground">
          <p>
            Só os bancos que trabalham <strong>por arquivo</strong> precisam disso. Nos bancos ligados direto
            (como Inter e Asaas) o boleto vai para o banco na hora e o pagamento é baixado sozinho.
          </p>

          <div className="space-y-1">
            <div className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">Remessa</div>
            <p>
              O arquivo de remessa de cada boleto é gerado quando o boleto é emitido. Envie esse arquivo no
              site do banco para o boleto ficar registrado. No Inter por arquivo, um arquivo só leva todos os
              boletos: a página da conta mostra o passo de hoje, no botão abaixo.
            </p>
          </div>

          <div className="space-y-2">
            <div className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">Retorno</div>
            <p>
              Baixe o arquivo de retorno no site do banco e envie aqui. A tela mostra o que vai mudar e os
              boletos pagos são baixados depois que você confirma.
            </p>
            {porArquivo.length > 0 ? (
              <ul className="space-y-2" data-contract="cob-retorno-contas">
                {porArquivo.map(g => {
                  const banco = DRIVERS[(g.key ?? g.driver ?? '') as keyof typeof DRIVERS]?.nome;
                  return (
                    <li key={g.id}>
                      <Button size="sm" variant="outline" className="w-full justify-start" asChild>
                        <a href={`/settings/payment-gateways/${g.id}/cnab-retorno`}>
                          <Upload className="h-3 w-3" />
                          <span className="flex-1 text-left">{ehInterPorArquivo(g) ? 'Arquivos do Inter' : 'Enviar retorno'} · {g.nome}{banco && banco !== g.nome ? ` (${banco})` : ''}</span>
                          {!g.ativo && <span className="text-[11px] text-muted-foreground">desativada</span>}
                          <ArrowRight className="h-3 w-3" />
                        </a>
                      </Button>
                    </li>
                  );
                })}
              </ul>
            ) : (
              <p className="bg-muted border border-border rounded px-3 py-2 text-[12px] text-muted-foreground">
                Nenhuma conta por arquivo está configurada. Se o seu banco trabalha assim, cadastre-o em Gateways.
              </p>
            )}
          </div>
        </div>

        <div className="border-t border-border p-3 flex items-center gap-2 bg-muted/60">
          <div className="flex-1" />
          <Button size="sm" variant="outline" asChild>
            <a href="/settings/payment-gateways"><Settings className="h-3 w-3" />Abrir Gateways</a>
          </Button>
        </div>
      </div>
    </div>
  );
}
