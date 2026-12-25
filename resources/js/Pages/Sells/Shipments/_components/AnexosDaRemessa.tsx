// Anexos da remessa (comprovante, foto da entrega) no drawer. Mesmos endereços do modal antigo:
// POST /attach-medias-to-model para anexar e GET /delete-media/{id} para excluir. Entram e saem na hora.
import { useRef, useState } from 'react';
import { FileText, Paperclip, Trash2 } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';

export interface AnexoDaRemessa {
  id: number;
  nome: string;
  url: string;
  imagem: boolean;
  por: string;
}

/** O limite do servidor (constants.document_size_limit). Acima dele o arquivo seria descartado sem aviso. */
const LIMITE = 5_000_000;

export default function AnexosDaRemessa({ venda, anexos, podeExcluir, urls, csrf, reler }: {
  venda: number;
  anexos: AnexoDaRemessa[];
  podeExcluir: boolean;
  urls: { anexar: string; excluirAnexo: string };
  csrf: () => string;
  /** Relê os anexos do servidor e devolve quantos são. */
  reler: () => Promise<number>;
}) {
  const [enviando, setEnviando] = useState(false);
  const entrada = useRef<HTMLInputElement>(null);
  const { pedir, dialogo } = useConfirmarAcao();

  const anexar = async (arquivos: File[]) => {
    const grandes = arquivos.filter((a) => a.size > LIMITE);
    if (grandes.length > 0) toast.error(`Arquivo acima de 5 MB não entra: ${grandes.map((a) => a.name).join(', ')}.`);
    const bons = arquivos.filter((a) => a.size <= LIMITE);
    if (bons.length === 0) return;
    setEnviando(true);
    try {
      const corpo = new FormData();
      bons.forEach((a) => corpo.append('file[]', a));
      corpo.append('model_id', String(venda));
      corpo.append('model_type', 'App\\Transaction');
      corpo.append('model_media_type', 'shipping_document');
      const r = await fetch(urls.anexar, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() }, body: corpo });
      const json = (await r.json().catch(() => null)) as { success?: boolean } | null;
      if (!r.ok || !json?.success) throw new Error();
      // O servidor recusa em silêncio o tipo de arquivo perigoso: confere se entrou o que foi mandado.
      const entraram = (await reler()) - anexos.length;
      if (entraram < bons.length) toast.error('Um dos arquivos não foi aceito. Envie foto, PDF ou documento.');
      else toast.success(entraram === 1 ? 'Arquivo anexado.' : `${entraram} arquivos anexados.`);
    } catch {
      toast.error('Não foi possível anexar. Tente de novo.');
    } finally {
      setEnviando(false);
      if (entrada.current) entrada.current.value = '';
    }
  };

  const excluir = (a: AnexoDaRemessa) => pedir({
    titulo: `Excluir o anexo ${a.nome}?`,
    descricao: 'O arquivo é apagado e não dá para desfazer.',
    rotuloConfirmar: 'Excluir',
    perigo: true,
    onConfirmar: async () => {
      try {
        const r = await fetch(`${urls.excluirAnexo}${a.id}`, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        const json = (await r.json().catch(() => null)) as { success?: boolean } | null;
        if (!r.ok || !json?.success) throw new Error();
        await reler();
      } catch {
        toast.error('Não foi possível excluir o anexo.');
      }
    },
  });

  return (
    <Stack asChild gap={2} className="sm:col-span-2">
      <section aria-label="Anexos da remessa">
        <Inline gap={2} wrap>
          <h3 className="text-xs font-medium text-muted-foreground">Anexos</h3>
          <Button type="button" variant="outline" size="sm" className="ml-auto" disabled={enviando} onClick={() => entrada.current?.click()}>
            <Paperclip className="mr-1.5 size-4" aria-hidden />
            {enviando ? 'Enviando…' : 'Anexar foto ou documento'}
          </Button>
          <input ref={entrada} type="file" multiple hidden aria-label="Arquivos da remessa" onChange={(e) => void anexar([...(e.target.files ?? [])])} />
        </Inline>
        {anexos.length === 0 && <p className="text-sm text-muted-foreground">Nenhum anexo.</p>}
        <ul className="divide-y divide-border">
          {anexos.map((a) => (
            <li key={a.id}>
              <Inline gap={3} className="py-2">
                {a.imagem ? <img src={a.url} alt="" className="size-12 shrink-0 rounded-md border border-border object-cover" /> : <FileText className="size-6 shrink-0 text-muted-foreground" aria-hidden />}
                <Stack gap={0} className="min-w-0 flex-1 text-sm">
                  <a href={a.url} download={a.nome} className="inline-flex min-h-9 items-center break-all text-primary underline-offset-2 hover:underline">{a.nome}</a>
                  {a.por && <span className="text-xs text-muted-foreground">Enviado por {a.por}</span>}
                </Stack>
                {podeExcluir && (
                  <Button type="button" variant="ghost" size="icon" aria-label={`Excluir o anexo ${a.nome}`} onClick={() => excluir(a)}><Trash2 className="size-4" aria-hidden /></Button>
                )}
              </Inline>
            </li>
          ))}
        </ul>
        {dialogo}
      </section>
    </Stack>
  );
}
