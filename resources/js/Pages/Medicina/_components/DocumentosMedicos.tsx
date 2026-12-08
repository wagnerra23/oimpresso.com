// Documentos médicos do prontuário (US-MED-004/006/007 · ADR 0461 · ADR 0472): emitir e assinar com
// ICP-Brasil pelo serviço único da linha de cuidado. O documento não se altera; corrigir é emitir outro.
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { FileSignature, Plus } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { fmtDataHoraBr } from '@/Lib/datetime-br';

export interface DocumentoMedico {
  id: number;
  tipo: string;
  rotulo: string;
  conteudo: Record<string, unknown>;
  codigo: string;
  emitido_em: string;
  meu: boolean;
  assinatura: 'sem_assinatura' | 'valida' | 'invalidada';
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true, preserveState: true };
const SITUACAO: Record<DocumentoMedico['assinatura'], { rotulo: string; variante: 'success' | 'warning' | 'neutral' }> = {
  valida: { rotulo: 'assinado ICP-Brasil', variante: 'success' },
  invalidada: { rotulo: 'assinatura invalidada', variante: 'warning' },
  sem_assinatura: { rotulo: 'sem assinatura', variante: 'neutral' },
};

function GavetaDoDocumento({ titulo, descricao, onClose, children }: { titulo: string; descricao: string; onClose: () => void; children: ReactNode }) {
  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>{titulo}</SheetTitle>
          <SheetDescription>{descricao}</SheetDescription>
        </SheetHeader>
        {children}
      </SheetContent>
    </Sheet>
  );
}

function arquivoP7sEmBase64(arquivo: File): Promise<string> {
  return new Promise((resolve, reject) => {
    const leitor = new FileReader();
    leitor.onload = () => resolve(String(leitor.result).replace(/^data:[^,]*,/, ''));
    leitor.onerror = () => reject(leitor.error);
    leitor.readAsDataURL(arquivo);
  });
}

function Assinar({ doc, onClose }: { doc: DocumentoMedico; onClose: () => void }) {
  const form = useForm({ assinatura: '' });
  const url = `/assinaturas/medicina-documento/${doc.id}`;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(url, { ...OPCOES, onSuccess: onClose });
  };
  return (
    <GavetaDoDocumento titulo="Assinar com ICP-Brasil" descricao={`${doc.rotulo} de ${fmtDataHoraBr(doc.emitido_em)}. A assinatura vale para este documento exato.`} onClose={onClose}>
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <a className="text-sm text-primary underline" href={`${url}/documento`} download>1. Baixar o documento a assinar</a>
          <Label htmlFor={`med-p7s-${doc.id}`}>2. Envie a assinatura (.p7s) do seu assinador A1/A3</Label>
          <Input id={`med-p7s-${doc.id}`} type="file" accept=".p7s,.txt,application/pkcs7-signature"
            onChange={(e) => { const a = e.target.files?.[0]; if (a) void arquivoP7sEmBase64(a).then((b) => form.setData('assinatura', b)); }} />
          {form.errors.assinatura && <p className="text-xs text-destructive">{form.errors.assinatura}</p>}
          <Button type="submit" disabled={form.processing || form.data.assinatura === ''}>Assinar</Button>
        </form>
      </Stack>
    </GavetaDoDocumento>
  );
}

function NovoLaudo({ planoId, onClose }: { planoId: number; onClose: () => void }) {
  const form = useForm({ cid_principal: 'M79.7', criterios: '', limitacoes: '' });
  const erros = form.errors as Record<string, string | undefined>;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/medicina/planos/${planoId}/documentos/laudo`, { ...OPCOES, onSuccess: onClose });
  };
  return (
    <GavetaDoDocumento titulo="Laudo médico (Lei 15.176)" descricao="Os escores entram como estão hoje no prontuário. O laudo não se altera depois de emitido." onClose={onClose}>
      <Stack gap={3} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Label htmlFor="med-laudo-cid">CID-10 principal</Label>
          <Input id="med-laudo-cid" value={form.data.cid_principal} onChange={(e) => form.setData('cid_principal', e.target.value.toUpperCase())} />
          {erros.cid_principal && <p className="text-xs text-destructive">{erros.cid_principal}</p>}
          <Label htmlFor="med-laudo-crit">Critérios clínicos</Label>
          <Textarea id="med-laudo-crit" rows={4} value={form.data.criterios} onChange={(e) => form.setData('criterios', e.target.value)} />
          {erros.criterios && <p className="text-xs text-destructive">{erros.criterios}</p>}
          <Label htmlFor="med-laudo-lim">Limitações funcionais</Label>
          <Textarea id="med-laudo-lim" rows={4} value={form.data.limitacoes} onChange={(e) => form.setData('limitacoes', e.target.value)} />
          {erros.limitacoes && <p className="text-xs text-destructive">{erros.limitacoes}</p>}
          <Button type="submit" disabled={form.processing}>Emitir laudo</Button>
        </form>
      </Stack>
    </GavetaDoDocumento>
  );
}

export default function DocumentosMedicos({ planoId, podeEmitir, documentos }: { planoId: number; podeEmitir: boolean; documentos: DocumentoMedico[] }) {
  const [aberto, setAberto] = useState<'laudo' | DocumentoMedico | null>(null);
  return (
    <Stack gap={3} className={CARTAO} data-contract="med-documentos" aria-labelledby="med-documentos-titulo" asChild>
      <section>
        <Inline gap={2} align="center" justify="between" wrap>
          <h2 id="med-documentos-titulo" className={ROTULO}>Documentos médicos</h2>
          {podeEmitir && <Button size="sm" variant="outline" onClick={() => setAberto('laudo')}><Plus className="size-4" aria-hidden="true" /> Laudo</Button>}
        </Inline>
        {documentos.length === 0 ? (
          <p className="text-sm text-muted-foreground">Nenhum documento emitido.</p>
        ) : (
          <Stack gap={0} divider asChild>
            <ul>
              {documentos.map((d) => (
                <Inline key={d.id} gap={2} align="center" justify="between" wrap className="py-2" asChild>
                  <li>
                    <Stack gap={0}>
                      <span className="text-sm font-medium">{d.rotulo}</span>
                      <span className="font-mono text-xs tabular-nums text-muted-foreground">{fmtDataHoraBr(d.emitido_em)} · código {d.codigo.slice(0, 8)}</span>
                    </Stack>
                    <Inline gap={2} align="center">
                      <Badge variant={SITUACAO[d.assinatura].variante}>{SITUACAO[d.assinatura].rotulo}</Badge>
                      {d.meu && d.assinatura !== 'valida' && (
                        <Button size="sm" variant="ghost" onClick={() => setAberto(d)}><FileSignature className="size-4" aria-hidden="true" /> Assinar</Button>
                      )}
                    </Inline>
                  </li>
                </Inline>
              ))}
            </ul>
          </Stack>
        )}
        {aberto === 'laudo' && <NovoLaudo planoId={planoId} onClose={() => setAberto(null)} />}
        {aberto !== null && aberto !== 'laudo' && <Assinar doc={aberto} onClose={() => setAberto(null)} />}
      </section>
    </Stack>
  );
}
