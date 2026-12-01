// Assinatura ICP-Brasil (US-SS-002/003). O profissional baixa o documento exato, assina no assinador
// dele (token A3 ou certificado A1) e envia o arquivo .p7s (CMS destacado). O servidor confere a
// assinatura contra o documento; a chave privada nunca sai do assinador do profissional.
import { useForm } from '@inertiajs/react';
import { useEffect, useState, type ChangeEvent, type FormEvent } from 'react';
import { Download, PenLine } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';

interface Props {
  titulo: string;
  documento: string;
  url: string;
  nomeArquivo: string;
  onClose: () => void;
}

async function sha256(texto: string): Promise<string> {
  const buf = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(texto));
  return Array.from(new Uint8Array(buf)).map((b) => b.toString(16).padStart(2, '0')).join('');
}

export default function AssinarIcp({ titulo, documento, url, nomeArquivo, onClose }: Props) {
  const form = useForm({ assinatura: '' });
  const [hash, setHash] = useState('');

  useEffect(() => {
    sha256(documento).then(setHash).catch(() => setHash(''));
  }, [documento]);

  const baixar = () => {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([documento], { type: 'application/json' }));
    a.download = nomeArquivo;
    a.click();
    URL.revokeObjectURL(a.href);
  };

  const lerArquivo = (e: ChangeEvent<HTMLInputElement>) => {
    const arq = e.target.files?.[0];
    if (!arq) return;
    const leitor = new FileReader();
    leitor.onload = () => {
      const bytes = new Uint8Array(leitor.result as ArrayBuffer);
      let bin = '';
      bytes.forEach((b) => (bin += String.fromCharCode(b)));
      form.setData('assinatura', btoa(bin));
    };
    leitor.readAsArrayBuffer(arq);
  };

  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(url, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>{titulo}</SheetTitle>
          <SheetDescription>Assinatura digital com certificado ICP-Brasil. Depois de assinado, o texto não muda mais.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="px-4" asChild>
          <form onSubmit={enviar}>
            <Stack gap={1}>
              <span className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">1 · Baixe o documento</span>
              <Inline gap={2} align="center" wrap>
                <Button type="button" variant="outline" onClick={baixar}><Download className="size-4" aria-hidden="true" /> Baixar documento</Button>
              </Inline>
              <span className="break-all font-mono text-xs tabular-nums text-muted-foreground">SHA-256 {hash || '…'}</span>
            </Stack>
            <Stack gap={1}>
              <span className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">2 · Assine no seu assinador ICP-Brasil</span>
              <p className="text-sm text-muted-foreground">Use a assinatura destacada (arquivo .p7s) sem alterar o documento.</p>
            </Stack>
            <Stack gap={1}>
              <Label htmlFor="ss-p7s">3 · Envie o arquivo .p7s</Label>
              <Input id="ss-p7s" type="file" accept=".p7s,.p7m,application/pkcs7-signature" onChange={lerArquivo} />
              {form.errors.assinatura && <p className="text-xs text-destructive">{form.errors.assinatura}</p>}
            </Stack>
            <Inline justify="end">
              <Button type="submit" disabled={form.processing || form.data.assinatura === ''}><PenLine className="size-4" aria-hidden="true" /> Assinar</Button>
            </Inline>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
