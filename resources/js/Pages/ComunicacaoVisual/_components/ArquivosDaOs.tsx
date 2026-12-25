/** Arte e fotos da OS (UC-CVFIC-01): a arte chega depois do aceite, é trocada ou sai. Formato e tamanho quem confere é a API. */
import { Paperclip, Upload } from 'lucide-react';

import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Inline, Stack } from '@/Components/layout';
import type { PedidoConfirmacao } from '@/Hooks/useConfirmarAcao';
import { API, chamar } from '../_lib/campo';
import { TextoDaArte } from './Automacao';
import { ConferenciaDaArte } from './DiaADiaDaOs';
import type { Agir, Mudancas } from './MudancasDaOs';

/** O mesmo teto de `comunicacao-visual.arte_max_mb`. */
const MAIOR_ARQUIVO = 50 * 1024 * 1024;
const ACEITA = '.pdf,.jpg,.jpeg,.png,.ai,.eps,.cdr,.tif,.tiff,.psd';

function EscolherArquivo({ rotulo, nome = rotulo, varios = false, ocupado, onEscolher, discreto = false }: { rotulo: string; nome?: string; varios?: boolean; ocupado: boolean; onEscolher: (f: File[]) => void; discreto?: boolean }) {
  return (
    <label className={`inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-md px-3 text-sm focus-within:ring-2 focus-within:ring-ring hover:bg-muted has-[:disabled]:pointer-events-none has-[:disabled]:opacity-50 ${discreto ? '' : 'border border-border'}`}>
      {!discreto && <Upload className="h-4 w-4" aria-hidden="true" />} {rotulo}
      <input type="file" accept={ACEITA} multiple={varios} className="sr-only" aria-label={nome} disabled={ocupado}
        onChange={(e) => { const f = Array.from(e.target.files ?? []); e.target.value = ''; if (f.length > 0) onEscolher(f); }} />
    </label>
  );
}

export function ArquivosDaOs({ osId, arquivos, m, aprovada, podeAnexar, podeRevisar, ocupado, agir, pedir }: {
  osId: number; arquivos: { id: number; nome: string; url: string }[]; m?: Mudancas; aprovada: boolean; podeAnexar: boolean; podeRevisar: boolean; ocupado: boolean; agir: Agir; pedir: (p: PedidoConfirmacao) => void;
}) {
  const url = `${API}/os/${osId}/arquivos`;
  const mandar = (f: File[], troca?: number) => {
    // Um envio por arquivo: juntos, passariam do tamanho que o servidor recebe de uma vez.
    agir(async () => {
      const grande = f.find((x) => x.size > MAIOR_ARQUIVO);
      if (grande) throw new Error(`${grande.name} tem mais de 50 MB. Exporte em PDF ou diminua a arte.`);
      for (const [i, x] of f.entries()) {
        const corpo = new FormData();
        corpo.append('arquivos[]', x);
        if (troca && i === 0) corpo.append('troca', String(troca));
        await chamar('POST', url, corpo);
      }
    });
  };
  const volta = aprovada ? ' A arte está aprovada e volta a esperar a aprovação do cliente.' : '';

  return (
    <Card data-contract="arquivos">
      <CardHeader><CardTitle className="text-sm font-medium"><Inline asChild gap={2}><span><Paperclip className="h-4 w-4 text-primary" aria-hidden="true" /> Arquivos</span></Inline></CardTitle></CardHeader>
      <CardContent>
        <Stack gap={3}>
          {arquivos.length === 0 ? (
            <p className="text-sm text-muted-foreground">{podeAnexar ? 'Nenhum arquivo ainda. Anexe a arte quando o cliente mandar.' : 'Nenhum arquivo nesta OS.'}</p>
          ) : (
            <ul className="divide-y divide-border">
              {arquivos.map((a) => (
                <li key={a.id} className="py-2 text-sm">
                  <Inline wrap gap={1}>
                    <a href={a.url} target="_blank" rel="noreferrer" className="min-w-0 break-all text-primary underline-offset-2 hover:underline">{a.nome}</a>
                    {podeAnexar && (
                      <Inline gap={1} className="ml-auto">
                        <EscolherArquivo discreto rotulo="Trocar" nome={`Trocar ${a.nome}`} ocupado={ocupado} onEscolher={(f) => mandar(f.slice(0, 1), a.id)} />
                        <Button type="button" size="sm" variant="ghost" disabled={ocupado} aria-label={`Remover ${a.nome}`}
                          onClick={() => pedir({ titulo: 'Remover o arquivo?', descricao: `${a.nome} sai desta OS.${volta}`, rotuloConfirmar: 'Remover', perigo: true, onConfirmar: () => agir(() => chamar('DELETE', `${url}/${a.id}`)) })}>Remover</Button>
                      </Inline>
                    )}
                  </Inline>
                  {m?.arquivos_conferidos?.[a.id] && <ConferenciaDaArte c={m.arquivos_conferidos[a.id]!} />}
                  {m?.artes_revisadas && <TextoDaArte osId={osId} arquivoId={a.id} nome={a.nome} revisada={m.artes_revisadas[a.id]} podeMudar={podeRevisar} />}
                </li>
              ))}
            </ul>
          )}
          {podeAnexar && (
            <Inline wrap gap={2}>
              <EscolherArquivo rotulo="Anexar arquivo" varios ocupado={ocupado} onEscolher={(f) => mandar(f)} />
              {aprovada && <span className="text-xs text-muted-foreground">A arte está aprovada: se o arquivo mudar, ela volta a esperar aprovação.</span>}
            </Inline>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}
