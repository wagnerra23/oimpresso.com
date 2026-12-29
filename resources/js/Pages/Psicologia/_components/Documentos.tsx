// Documentos da Res. CFP 06/2019 (US-PSI-005 · UC-PSIP-08). Cada tipo tem o seu modelo; a declaração
// recusa sintoma, diagnóstico e CID no servidor. Assinatura ICP-Brasil pela rota única da Linha de
// cuidado: baixar o documento exato, assinar no A1/A3 e enviar o .p7s.
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { FileSignature } from 'lucide-react';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { dataBR } from './tipos';
import { hojeLocal } from '@/Lib/datetime-br';

export interface DocumentoEmitido {
  id: number;
  tipo: string;
  emitido_em: string;
  finalidade: string;
  texto: string;
  assinatura: { situacao: 'sem_assinatura' | 'valida' | 'invalidada'; versao: number | null };
}

function p7sEmBase64(arquivo: File): Promise<string> {
  return arquivo.arrayBuffer().then((b) => btoa(String.fromCharCode(...new Uint8Array(b))));
}

function Emitir({ planoId, tipos }: { planoId: number; tipos: Record<string, string> }) {
  const { data, setData, post, processing, errors, reset } = useForm({ tipo: 'declaracao', emitido_em: hojeLocal(), finalidade: '', texto: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    post(`/psicologia/planos/${planoId}/documentos`, { preserveScroll: true, onSuccess: () => reset('finalidade', 'texto') });
  };
  return (
    <Stack gap={2} asChild>
      <form onSubmit={enviar} aria-label="Emitir documento">
        <Inline gap={2} wrap align="end">
          <Stack gap={1}>
            <Label htmlFor="psi-doc-tipo">Documento</Label>
            <Select value={data.tipo} onValueChange={(v) => setData('tipo', v)}>
              <SelectTrigger id="psi-doc-tipo" className="w-72"><SelectValue /></SelectTrigger>
              <SelectContent>{Object.entries(tipos).map(([k, v]) => <SelectItem key={k} value={k}>{v}</SelectItem>)}</SelectContent>
            </Select>
          </Stack>
          <Stack gap={1}>
            <Label htmlFor="psi-doc-data">Emitido em</Label>
            <Input id="psi-doc-data" type="date" value={data.emitido_em} onChange={(e) => setData('emitido_em', e.target.value)} />
          </Stack>
        </Inline>
        <Label htmlFor="psi-doc-fin">Finalidade</Label>
        <Input id="psi-doc-fin" value={data.finalidade} onChange={(e) => setData('finalidade', e.target.value)} />
        <Label htmlFor="psi-doc-texto">Texto</Label>
        <Textarea id="psi-doc-texto" rows={5} value={data.texto} onChange={(e) => setData('texto', e.target.value)} />
        {data.tipo === 'declaracao' && <p className="text-xs text-muted-foreground">A declaração informa comparecimento, horário e acompanhamento. Não cite sintoma, diagnóstico nem CID.</p>}
        {Object.entries(errors).map(([k, m]) => <p key={k} className="text-xs text-destructive">{m}</p>)}
        <Button type="submit" size="sm" disabled={processing} className="self-start">Emitir</Button>
      </form>
    </Stack>
  );
}

function Assinar({ doc }: { doc: DocumentoEmitido }) {
  const form = useForm({ assinatura: '' });
  const url = `/assinaturas/psicologia-documento/${doc.id}`;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(url, { preserveScroll: true });
  };
  return (
    <Inline gap={2} wrap align="center" asChild>
      <form onSubmit={enviar} aria-label={`Assinar documento nº ${doc.id}`}>
        <a className="text-xs text-primary underline" href={`${url}/documento`} download>Baixar para assinar</a>
        <Input type="file" className="w-56" accept=".p7s,application/pkcs7-signature" aria-label="Assinatura .p7s"
          onChange={(e) => { const f = e.target.files?.[0]; if (f) void p7sEmBase64(f).then((b) => form.setData('assinatura', b)); }} />
        <Button type="submit" size="sm" variant="outline" disabled={form.processing || form.data.assinatura === ''}><FileSignature className="size-4" aria-hidden="true" /> Assinar</Button>
        {form.errors.assinatura && <span className="text-xs text-destructive">{form.errors.assinatura}</span>}
      </form>
    </Inline>
  );
}

export function DocumentosPaciente({ planoId, tipos, documentos, escrever }: { planoId: number; tipos: Record<string, string>; documentos: DocumentoEmitido[]; escrever: boolean }) {
  const [aberto, setAberto] = useState(false);
  return (
    <Stack gap={3}>
      {escrever && (aberto ? <Emitir planoId={planoId} tipos={tipos} /> : <Button size="sm" variant="outline" className="self-start" onClick={() => setAberto(true)}>Emitir documento</Button>)}
      {documentos.length === 0 ? (
        <EmptyState icon="file-text" title="Nenhum documento" description="Declarações, atestados e relatórios que você emitir aparecem aqui, só para você." />
      ) : (
        <Stack gap={0} divider asChild>
          <ol>
            {documentos.map((d) => (
              <Stack key={d.id} gap={1} className="py-3" asChild>
                <li>
                  <Inline gap={2} align="center" wrap className="text-xs text-muted-foreground">
                    <span className="font-mono tabular-nums">{dataBR(d.emitido_em)}</span>
                    <Badge variant="neutral">{tipos[d.tipo] ?? d.tipo}</Badge>
                    {d.assinatura.situacao === 'valida' && <Badge variant="success">assinado ICP-Brasil · v{d.assinatura.versao}</Badge>}
                    {d.assinatura.situacao === 'invalidada' && <Badge variant="danger">assinatura invalidada</Badge>}
                  </Inline>
                  <p className="text-sm font-medium">{d.finalidade}</p>
                  <p className="whitespace-pre-wrap text-sm">{d.texto}</p>
                  {d.assinatura.situacao !== 'valida' && <Assinar doc={d} />}
                </li>
              </Stack>
            ))}
          </ol>
        </Stack>
      )}
    </Stack>
  );
}
