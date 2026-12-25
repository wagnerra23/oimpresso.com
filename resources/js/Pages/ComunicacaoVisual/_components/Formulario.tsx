/** Peças pequenas dos formulários de manutenção, rede, pontos e terceirizados. */
import { useState, type FormEvent, type ReactNode } from 'react';

import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { linkWhatsApp } from '@/Lib/whatsapp';
import { CampoRotulado } from './campo';

export interface Opcao { id: number; nome: string }

export function EscolherUm({ id, rotulo, valor, onMudar, opcoes, vazio = 'Escolha' }: { id: string; rotulo: string; valor: string; onMudar: (v: string) => void; opcoes: Opcao[] | Record<string, string>; vazio?: string }) {
  const pares: [string, string][] = Array.isArray(opcoes) ? opcoes.map((o) => [String(o.id), o.nome]) : Object.entries(opcoes);
  return (
    <CampoRotulado id={id} rotulo={rotulo}>
      <Select value={valor} onValueChange={onMudar}>
        <SelectTrigger id={id} className="w-full"><SelectValue placeholder={vazio} /></SelectTrigger>
        <SelectContent>{pares.map(([k, n]) => <SelectItem key={k} value={k}>{n}</SelectItem>)}</SelectContent>
      </Select>
    </CampoRotulado>
  );
}

export function EscolherEquipe({ equipe, valor, onMudar }: { equipe: Opcao[]; valor: number[]; onMudar: (v: number[]) => void }) {
  return (
    <fieldset>
      <legend className="mb-1 text-sm font-medium">Quem vai</legend>
      <div className="max-h-40 overflow-y-auto rounded-md border border-border p-2">
        {equipe.map((p) => (
          <Inline asChild key={p.id} gap={2} className="min-h-9 text-sm">
            <Label className="font-normal"><Checkbox checked={valor.includes(p.id)} onCheckedChange={(x) => onMudar(x === true ? [...valor, p.id] : valor.filter((i) => i !== p.id))} />{p.nome}</Label>
          </Inline>
        ))}
      </div>
    </fieldset>
  );
}

/** Dia, início e fim numa linha. */
export interface Janela { dia: string; de: string; ate: string }
export function EscolherJanela({ id, valor, onMudar }: { id: string; valor: Janela; onMudar: (v: Janela) => void }) {
  return (
    <Inline wrap align="end" gap={2}>
      <CampoRotulado id={`${id}-dia`} rotulo="Dia"><Input id={`${id}-dia`} type="date" required value={valor.dia} onChange={(e) => onMudar({ ...valor, dia: e.target.value })} /></CampoRotulado>
      <CampoRotulado id={`${id}-de`} rotulo="Das"><Input id={`${id}-de`} type="time" required value={valor.de} onChange={(e) => onMudar({ ...valor, de: e.target.value })} /></CampoRotulado>
      <CampoRotulado id={`${id}-ate`} rotulo="Às"><Input id={`${id}-ate`} type="time" required value={valor.ate} onChange={(e) => onMudar({ ...valor, ate: e.target.value })} /></CampoRotulado>
    </Inline>
  );
}

export function Painelzinho({ nome, onEnviar, onVoltar, enviar, ocupado, pronto = true, children }: { nome: string; onEnviar: () => void; onVoltar?: () => void; enviar: string; ocupado: boolean; pronto?: boolean; children: ReactNode }) {
  return (
    <Stack asChild gap={3} className={onVoltar ? 'rounded-lg border bg-muted/30 p-4' : ''}>
      <form aria-label={nome} onSubmit={(e: FormEvent) => { e.preventDefault(); onEnviar(); }}>
        {children}
        <Inline gap={2}>
          <Button type="submit" size="sm" disabled={ocupado || !pronto}>{enviar}</Button>
          {onVoltar && <Button type="button" size="sm" variant="ghost" onClick={onVoltar}>Voltar</Button>}
        </Inline>
      </form>
    </Stack>
  );
}

export function Texto({ id, rotulo, valor, onMudar, tipo = 'text', ...x }: { id: string; rotulo: string; valor: string; onMudar: (v: string) => void; tipo?: string } & Omit<React.ComponentProps<'input'>, 'id' | 'value' | 'onChange' | 'type'>) {
  return <CampoRotulado id={id} rotulo={rotulo}><Input id={id} type={tipo} value={valor} onChange={(e) => onMudar(e.target.value)} {...x} /></CampoRotulado>;
}

/** O link só aparece aqui: a empresa copia ou abre a conversa com ele escrito. O sistema não envia. */
export function LinkPronto({ link, para, whatsapp, children }: { link: string; para: string; whatsapp?: { telefone: string | null | undefined; texto: string }; children?: ReactNode }) {
  const [copiou, setCopiou] = useState(false);
  return (
    <Stack gap={1} className="rounded-md border border-border bg-muted/30 p-3" role="status">
      <span className="text-sm">Link para {para}. Copie agora: ele não aparece de novo.</span>
      <Input readOnly aria-label={`Link para ${para}`} value={link} onFocus={(e) => e.target.select()} />
      <Inline wrap gap={2}>
        <Button type="button" size="sm" variant="outline" className="min-h-9" onClick={() => void navigator.clipboard?.writeText(link).then(() => setCopiou(true))}>{copiou ? 'Copiado' : 'Copiar'}</Button>
        {whatsapp && <Button asChild size="sm" variant="outline" className="min-h-9"><a href={linkWhatsApp(whatsapp.telefone, `${whatsapp.texto} ${link}`)} target="_blank" rel="noreferrer">Mandar no WhatsApp</a></Button>}
        {children}
      </Inline>
    </Stack>
  );
}

/** Texto que a pessoa manda, se quiser: copia ou abre a conversa. O sistema não envia. */
export function TextoPronto({ texto, telefone }: { texto: string; telefone: string | null }) {
  return (
    <Stack gap={2} className="rounded-md border border-border bg-muted/30 p-3">
      <p className="whitespace-pre-wrap text-sm">{texto}</p>
      <Inline gap={2}>
        <Button type="button" size="sm" variant="outline" onClick={() => void navigator.clipboard?.writeText(texto)}>Copiar</Button>
        <Button asChild size="sm" variant="ghost"><a href={linkWhatsApp(telefone, texto)} target="_blank" rel="noreferrer">Abrir no WhatsApp</a></Button>
      </Inline>
    </Stack>
  );
}
