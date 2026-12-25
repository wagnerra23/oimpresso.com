/**
 * DadosPessoaisDoCliente — o que o cliente autoriza receber e o pedido de apagar os dados (chave `dados_do_cliente`).
 * Com a chave desligada o servidor responde `ligado: false` e nada aparece. Quem decide se pode apagar é o servidor.
 */
import { useCallback, useEffect, useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

interface Dados {
  ligado: boolean;
  pode_alterar: boolean;
  /** Quem não vê o documento não baixa a cópia, que sai com ele inteiro. */
  pode_copiar?: boolean;
  pode_apagar: boolean;
  whatsapp: boolean | null;
  email: boolean | null;
  respondido_em: string | null;
  respondido_por: string | null;
  apagado_em: string | null;
  impedimentos: string[];
  avisos?: string[];
  formas: Record<string, string>;
  resumo?: Record<string, number>;
}
type Recusa = { message?: string; errors?: Record<string, string[]> };

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const dia = (d: string) => d.slice(0, 10).split('-').reverse().join('/');

export default function DadosPessoaisDoCliente({ contactId }: { contactId: number }) {
  const [dados, setDados] = useState<Dados | null>(null);
  const [aceita, setAceita] = useState({ whatsapp: false, email: false });
  const [porOnde, setPorOnde] = useState('loja');
  const [apagando, setApagando] = useState(false);
  const [palavra, setPalavra] = useState('');
  const [enviando, setEnviando] = useState(false);
  const [aviso, setAviso] = useState<{ erro: boolean; texto: string } | null>(null);

  const receber = useCallback((d: Dados) => {
    setDados(d);
    setAceita({ whatsapp: d.whatsapp === true, email: d.email === true });
  }, []);

  useEffect(() => {
    let vivo = true;
    setDados(null);
    setAviso(null);
    setApagando(false);
    setPalavra('');
    fetch(`/cliente/${contactId}/dados-pessoais`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then((r) => (r.ok ? (r.json() as Promise<Dados>) : null))
      .then((d) => { if (vivo && d) receber(d); })
      .catch(() => undefined);
    return () => { vivo = false; };
  }, [contactId, receber]);

  if (!dados?.ligado) return null;

  const enviar = async (caminho: string, corpo: unknown, certo: string) => {
    setEnviando(true);
    setAviso(null);
    try {
      const r = await fetch(`/cliente/${contactId}/dados-pessoais/${caminho}`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
        credentials: 'same-origin',
        body: JSON.stringify(corpo),
      });
      const j = (await r.json().catch(() => null)) as (Dados & Recusa) | null;
      if (r.ok && j) {
        receber(j);
        setApagando(false);
        setAviso({ erro: false, texto: certo });
      } else {
        setAviso({ erro: true, texto: Object.values(j?.errors ?? {})[0]?.[0] ?? j?.message ?? 'Não foi possível salvar. Tente de novo.' });
      }
    } catch {
      setAviso({ erro: true, texto: 'Sem conexão. Tente de novo.' });
    } finally {
      setEnviando(false);
    }
  };

  const recado = aviso && <p role={aviso.erro ? 'alert' : 'status'} className={aviso.erro ? 'text-sm text-destructive' : 'text-sm text-foreground'}>{aviso.texto}</p>;

  // O que o pedido não alcança (UC-VLOJ-531): antes, para dar tempo de completar o cadastro; depois, para ficar escrito.
  const avisos = (dados.avisos ?? []).map((a) => <p key={a} className="text-sm text-warning-fg">{a}</p>);

  if (dados.apagado_em) {
    return (
      <Stack gap={2} className="border-b border-border p-4" data-testid="dados-pessoais">
        <h3 className="text-sm font-semibold text-foreground">Dados pessoais</h3>
        <p className="text-sm text-muted-foreground">Apagados a pedido em {dia(dados.apagado_em)}. As vendas continuam guardadas, sem o nome.</p>
        {avisos}
        {recado}
      </Stack>
    );
  }

  return (
    <Stack gap={3} className="border-b border-border p-4" data-testid="dados-pessoais">
      <h3 className="text-sm font-semibold text-foreground">Dados pessoais</h3>
      <p className="text-xs text-muted-foreground">
        {dados.respondido_em ? `Resposta do cliente em ${dia(dados.respondido_em)}${dados.respondido_por ? ` (${dados.respondido_por.toLowerCase()})` : ''}.` : 'O cliente ainda não foi perguntado.'}
      </p>
      <Stack gap={2}>
        {([['whatsapp', 'Aceita receber mensagens pelo WhatsApp'], ['email', 'Aceita receber e-mails']] as const).map(([campo, texto]) => (
          <Inline key={campo} gap={2}>
            <Checkbox id={`dados-aceita-${campo}`} checked={aceita[campo]} disabled={!dados.pode_alterar || enviando} onCheckedChange={(v) => setAceita({ ...aceita, [campo]: v === true })} />
            <Label htmlFor={`dados-aceita-${campo}`} className="text-sm font-normal">{texto}</Label>
          </Inline>
        ))}
      </Stack>
      {(dados.pode_alterar || dados.pode_apagar) && (
        <Stack gap={1}>
          <Label htmlFor="dados-por-onde">Como o cliente respondeu ou pediu</Label>
          <Select value={porOnde} onValueChange={setPorOnde}>
            <SelectTrigger id="dados-por-onde"><SelectValue /></SelectTrigger>
            <SelectContent>{Object.entries(dados.formas).map(([v, t]) => <SelectItem key={v} value={v}>{t}</SelectItem>)}</SelectContent>
          </Select>
        </Stack>
      )}
      <Inline gap={2} wrap>
        {dados.pode_alterar && (
          <Button type="button" size="sm" disabled={enviando} onClick={() => void enviar('consentimento', { ...aceita, pedido_por: porOnde }, 'Resposta registrada.')}>Registrar resposta</Button>
        )}
        {dados.pode_copiar !== false && dados.pode_alterar && (
          <Button asChild size="sm" variant="outline"><a href={`/cliente/${contactId}/dados-pessoais/copia?pedido_por=${porOnde}`} download>Baixar dados a pedido</a></Button>
        )}
        {dados.pode_apagar && !apagando && (
          <Button type="button" size="sm" variant="outline" disabled={enviando} onClick={() => setApagando(true)}>Apagar dados a pedido</Button>
        )}
      </Inline>
      {apagando && (dados.impedimentos.length > 0 ? (
        <Stack gap={1} className="text-sm">
          <p className="text-foreground">Ainda não dá para apagar:</p>
          <ul className="list-disc pl-5 text-muted-foreground">{dados.impedimentos.map((i) => <li key={i}>{i}</li>)}</ul>
        </Stack>
      ) : (
        <Stack gap={2} className="rounded-md border border-border p-3">
          <p className="text-sm text-foreground">Somem nome, documento, telefone, e-mail, endereços, tamanhos, anotações, documentos, pessoas autorizadas e o texto das conversas. Ficam as vendas e os pagamentos, sem o nome. Nota fiscal já emitida não muda. Não dá para desfazer.</p>
          {avisos}
          <Label htmlFor="dados-palavra">Escreva APAGAR para confirmar</Label>
          <Input id="dados-palavra" autoComplete="off" value={palavra} onChange={(e) => setPalavra(e.target.value.toUpperCase())} />
          <Inline gap={2}>
            <Button type="button" size="sm" variant="destructive" disabled={enviando || palavra.trim() !== 'APAGAR'} onClick={() => void enviar('apagar', { pedido_por: porOnde, confirmar: 'APAGAR' }, 'Dados apagados.')}>Apagar os dados</Button>
            <Button type="button" size="sm" variant="ghost" disabled={enviando} onClick={() => { setApagando(false); setPalavra(''); }}>Voltar</Button>
          </Inline>
        </Stack>
      ))}
      {recado}
    </Stack>
  );
}
