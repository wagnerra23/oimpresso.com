// Documentos médicos do prontuário (US-MED-004/006/007 · ADR 0461 · ADR 0472): emitir e assinar com
// ICP-Brasil pelo serviço único da linha de cuidado. O documento não se altera; corrigir é emitir outro.
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { FileSignature, Plus, QrCode } from 'lucide-react';
import QRCode from 'react-qr-code';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { fmtDataHoraBr } from '@/Lib/datetime-br';

export interface DocumentoMedico {
  id: number;
  tipo: string;
  rotulo: string;
  conteudo: Record<string, unknown>;
  codigo: string;
  verificacao_url: string;
  emitido_em: string;
  meu: boolean;
  assinatura: 'sem_assinatura' | 'valida' | 'invalidada';
}

export interface OpcoesDocumento {
  kit_exames: { codigo: string; nome: string }[];
  profissionais: { id: number; rotulo: string }[];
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

function NovoPedidoExames({ planoId, kit, onClose }: { planoId: number; kit: OpcoesDocumento['kit_exames']; onClose: () => void }) {
  const form = useForm<{ exames: string[]; indicacao: string }>({ exames: [], indicacao: '' });
  const erros = form.errors as Record<string, string | undefined>;
  const alternar = (codigo: string) => form.setData('exames', form.data.exames.includes(codigo) ? form.data.exames.filter((c) => c !== codigo) : [...form.data.exames, codigo]);
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/medicina/planos/${planoId}/documentos/exames`, { ...OPCOES, onSuccess: onClose });
  };
  return (
    <GavetaDoDocumento titulo="Pedido de exames" descricao="Marque o que vai pedir. O sistema não interpreta resultado." onClose={onClose}>
      <Stack gap={3} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Stack gap={2} asChild>
          <fieldset>
            <legend className={ROTULO}>Kit de exames</legend>
            {kit.map((k) => (
              <Inline key={k.codigo} gap={2} className="min-h-11 text-sm" asChild>
              <label htmlFor={`med-exame-${k.codigo}`}>
                <Checkbox id={`med-exame-${k.codigo}`} checked={form.data.exames.includes(k.codigo)} onCheckedChange={() => alternar(k.codigo)} />
                {k.nome}
              </label>
              </Inline>
            ))}
          </fieldset>
          </Stack>
          {(erros.exames ?? erros['exames.0']) && <p className="text-xs text-destructive">{erros.exames ?? erros['exames.0']}</p>}
          <Label htmlFor="med-exames-ind">Indicação (opcional)</Label>
          <Textarea id="med-exames-ind" rows={3} value={form.data.indicacao} onChange={(e) => form.setData('indicacao', e.target.value)} />
          <Button type="submit" disabled={form.processing || form.data.exames.length === 0}>Emitir pedido</Button>
        </form>
      </Stack>
    </GavetaDoDocumento>
  );
}

function NovoEncaminhamento({ planoId, profissionais, onClose }: { planoId: number; profissionais: OpcoesDocumento['profissionais']; onClose: () => void }) {
  const form = useForm({ membro_id: '', motivo: '' });
  const erros = form.errors as Record<string, string | undefined>;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/medicina/planos/${planoId}/documentos/encaminhamento`, { ...OPCOES, onSuccess: onClose });
  };
  return (
    <GavetaDoDocumento titulo="Encaminhamento interno" descricao="Para um profissional da equipe deste plano." onClose={onClose}>
      <Stack gap={3} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Label htmlFor="med-enc-para">Para</Label>
          <Select value={form.data.membro_id} onValueChange={(v) => form.setData('membro_id', v)}>
            <SelectTrigger id="med-enc-para"><SelectValue placeholder="Escolha o profissional" /></SelectTrigger>
            <SelectContent>
              {profissionais.map((p) => <SafeSelectItem key={p.id} value={String(p.id)}>{p.rotulo}</SafeSelectItem>)}
            </SelectContent>
          </Select>
          {erros.membro_id && <p className="text-xs text-destructive">{erros.membro_id}</p>}
          <Label htmlFor="med-enc-motivo">Motivo</Label>
          <Textarea id="med-enc-motivo" rows={4} value={form.data.motivo} onChange={(e) => form.setData('motivo', e.target.value)} />
          {erros.motivo && <p className="text-xs text-destructive">{erros.motivo}</p>}
          <Button type="submit" disabled={form.processing || form.data.membro_id === ''}>Emitir encaminhamento</Button>
        </form>
      </Stack>
    </GavetaDoDocumento>
  );
}

function NovoAtestado({ planoId, onClose }: { planoId: number; onClose: () => void }) {
  const hoje = new Date().toISOString().slice(0, 10);
  const form = useForm({ finalidade: 'afastamento', inicio: hoje, dias: '1', cid_principal: '', cid_autorizado: false });
  const erros = form.errors as Record<string, string | undefined>;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/medicina/planos/${planoId}/documentos/atestado`, { ...OPCOES, onSuccess: onClose });
  };
  return (
    <GavetaDoDocumento titulo="Atestado médico" descricao="O CID só entra com a autorização do paciente (CFM Res. 1.658/2002)." onClose={onClose}>
      <Stack gap={3} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Label htmlFor="med-at-fin">Finalidade</Label>
          <Select value={form.data.finalidade} onValueChange={(v) => form.setData('finalidade', v)}>
            <SelectTrigger id="med-at-fin"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SafeSelectItem value="afastamento">Afastamento</SafeSelectItem>
              <SafeSelectItem value="comparecimento">Comparecimento à consulta</SafeSelectItem>
            </SelectContent>
          </Select>
          <Label htmlFor="med-at-inicio">Data</Label>
          <Input id="med-at-inicio" type="date" value={form.data.inicio} onChange={(e) => form.setData('inicio', e.target.value)} />
          {erros.inicio && <p className="text-xs text-destructive">{erros.inicio}</p>}
          {form.data.finalidade === 'afastamento' && (
            <>
              <Label htmlFor="med-at-dias">Dias de afastamento</Label>
              <Input id="med-at-dias" type="number" min={1} max={365} value={form.data.dias} onChange={(e) => form.setData('dias', e.target.value)} />
              {erros.dias && <p className="text-xs text-destructive">{erros.dias}</p>}
            </>
          )}
          <Label htmlFor="med-at-cid">CID-10 (opcional)</Label>
          <Input id="med-at-cid" value={form.data.cid_principal} onChange={(e) => form.setData('cid_principal', e.target.value.toUpperCase())} />
          {erros.cid_principal && <p className="text-xs text-destructive">{erros.cid_principal}</p>}
          {form.data.cid_principal !== '' && (
            <Inline gap={2} className="min-h-11 text-sm" asChild>
              <label htmlFor="med-at-cid-autorizado">
                <Checkbox id="med-at-cid-autorizado" checked={form.data.cid_autorizado} onCheckedChange={(v) => form.setData('cid_autorizado', v === true)} />
                O paciente autorizou o CID no atestado
              </label>
            </Inline>
          )}
          {erros.cid_autorizado && <p className="text-xs text-destructive">{erros.cid_autorizado}</p>}
          <Button type="submit" disabled={form.processing}>Emitir atestado</Button>
        </form>
      </Stack>
    </GavetaDoDocumento>
  );
}

function Verificacao({ doc, onClose }: { doc: DocumentoMedico; onClose: () => void }) {
  return (
    <GavetaDoDocumento titulo="QR de verificação" descricao="Quem lê o QR confirma o documento, a data, o CRM e a assinatura. Nada clínico aparece." onClose={onClose}>
      <Stack gap={3} className="items-start px-4">
        <div className="rounded-md bg-white p-3">
          <QRCode value={doc.verificacao_url} size={160} fgColor="black" bgColor="white" title={`QR de verificação: ${doc.rotulo}`} />
        </div>
        <a className="break-all text-sm text-primary underline" href={doc.verificacao_url} target="_blank" rel="noreferrer">{doc.verificacao_url}</a>
      </Stack>
    </GavetaDoDocumento>
  );
}

type Novo = 'laudo' | 'exames' | 'encaminhamento' | 'atestado';

export default function DocumentosMedicos({ planoId, podeEmitir, documentos, opcoes }: { planoId: number; podeEmitir: boolean; documentos: DocumentoMedico[]; opcoes: OpcoesDocumento }) {
  const [aberto, setAberto] = useState<Novo | DocumentoMedico | null>(null);
  const [qr, setQr] = useState<DocumentoMedico | null>(null);
  return (
    <Stack gap={3} className={CARTAO} data-contract="med-documentos" aria-labelledby="med-documentos-titulo" asChild>
      <section>
        <Inline gap={2} align="center" justify="between" wrap>
          <h2 id="med-documentos-titulo" className={ROTULO}>Documentos médicos</h2>
          {podeEmitir && (
            <Inline gap={2} wrap>
              <Button size="sm" variant="outline" onClick={() => setAberto('laudo')}><Plus className="size-4" aria-hidden="true" /> Laudo</Button>
              <Button size="sm" variant="outline" onClick={() => setAberto('exames')}><Plus className="size-4" aria-hidden="true" /> Exames</Button>
              <Button size="sm" variant="outline" disabled={opcoes.profissionais.length === 0} onClick={() => setAberto('encaminhamento')}><Plus className="size-4" aria-hidden="true" /> Encaminhamento</Button>
              <Button size="sm" variant="outline" onClick={() => setAberto('atestado')}><Plus className="size-4" aria-hidden="true" /> Atestado</Button>
            </Inline>
          )}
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
                      <Button size="sm" variant="ghost" aria-label={`QR de verificação: ${d.rotulo}`} onClick={() => setQr(d)}><QrCode className="size-4" aria-hidden="true" /></Button>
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
        {aberto === 'atestado' && <NovoAtestado planoId={planoId} onClose={() => setAberto(null)} />}
        {qr !== null && <Verificacao doc={qr} onClose={() => setQr(null)} />}
        {aberto === 'exames' && <NovoPedidoExames planoId={planoId} kit={opcoes.kit_exames} onClose={() => setAberto(null)} />}
        {aberto === 'encaminhamento' && <NovoEncaminhamento planoId={planoId} profissionais={opcoes.profissionais} onClose={() => setAberto(null)} />}
        {aberto !== null && typeof aberto === 'object' && <Assinar doc={aberto} onClose={() => setAberto(null)} />}
      </section>
    </Stack>
  );
}
