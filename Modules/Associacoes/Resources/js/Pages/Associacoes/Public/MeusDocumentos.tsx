// @memcofre
//   tela: /associacoes/m/{token}/documentos
//   module: Associacoes
//   stories: US-ASSOC-007 · 013 · 014 (UC-AMDOC-01..05 · UC-AMB-50 · UC-ASSOCD-08)
//   permissao: pública (sem login) — mesmo link + PIN da área do associado
//
// "Meus documentos e pedidos" na área da associada: manda foto ou PDF do que é dela (identidade,
// residência, negativa) e acompanha a situação — a recusa mostra o motivo; vê a conferência do laudo
// ("6 de 7" e o que falta), nunca o conteúdo; e registra onde o pedido travou. Nada disso é público.
// Laudo, exame e receita não entram aqui: vão para o app de saúde (núcleo do paciente).
// Celular primeiro: letra de 16 px, alvos de 44 px, sem jargão.
import { Head } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, FileText, HeartPulse, MapPin, Upload, Users } from 'lucide-react';
import { Inline, Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';

interface Doc { id: number; tipo: string; nome: string; situacao: string; recusa_motivo: string | null; enviado_em: string }
interface Negativa { id: number; orgao: string; etapa: string; cidade: string | null; o_que_disseram: string | null; tem_documento: boolean; em: string | null }
interface Estado {
  associacao: string | null;
  tipos: { chave: string; nome: string }[];
  documentos: Doc[];
  laudo: { conferidos: number; total: number; situacao: string; motivo: string | null; em: string } | null;
  negativas: Negativa[];
  pedidos: { id: number; titulo: string }[];
  orgaos: Record<string, string>;
  etapas: Record<string, string>;
  app_de_saude: boolean;
}
interface Props extends Estado { token: string }

const SITUACAO: Record<string, { rotulo: string; variante: 'neutral' | 'info' | 'success' | 'danger' }> = {
  enviado: { rotulo: 'Recebido', variante: 'neutral' },
  em_conferencia: { rotulo: 'Em conferência', variante: 'info' },
  aceito: { rotulo: 'Aceito', variante: 'success' },
  recusado: { rotulo: 'Precisa enviar de novo', variante: 'danger' },
};
const dataBr = (iso: string | null | undefined) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '—');
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

async function enviar(url: string, corpo: FormData) {
  const res = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: corpo,
  });
  const r = (await res.json().catch(() => ({}))) as Partial<Estado> & { message?: string; errors?: Record<string, string[]> };
  return { ok: res.ok, json: r, erro: r.errors ? Object.values(r.errors)[0]?.[0] : r.message };
}

function Moldura({ token, associacao, children }: { token: string; associacao: string | null; children: ReactNode }) {
  return (
    <Stack align="center" className="min-h-dvh bg-muted/40 text-foreground" data-screen-label="Associações · Meus documentos e pedidos">
      <Head title="Meus documentos e pedidos" />
      <Stack asChild gap={5} className="w-full max-w-md px-4 pb-10">
        <main>
          <Stack gap={3} className="-mx-4 rounded-b-lg bg-primary px-5 py-5 text-primary-foreground">
            <a href={`/associacoes/m/${token}`} className="min-h-11 w-fit py-2 text-base font-medium text-primary-foreground/90" data-contract="assoc-docs-voltar">
              <Inline gap={2} asChild><span><ArrowLeft className="size-5" aria-hidden="true" />Voltar</span></Inline>
            </a>
            <Inline gap={2}><Users className="size-4" aria-hidden="true" /><Text size="base">{associacao || 'Minha associação'}</Text></Inline>
            <h1 className="text-2xl font-semibold leading-tight">Meus documentos e pedidos</h1>
          </Stack>
          {children}
        </main>
      </Stack>
    </Stack>
  );
}

function EnviarDocumento({ token, tipos, onEstado }: { token: string; tipos: Estado['tipos']; onEstado: (e: Estado) => void }) {
  const [tipo, setTipo] = useState(tipos[0]?.chave ?? '');
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [ok, setOk] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const mandar = async (e: FormEvent) => {
    e.preventDefault();
    if (!arquivo || !tipo) return;
    setEnviando(true);
    const fd = new FormData();
    fd.append('tipo', tipo);
    fd.append('arquivo', arquivo);
    const r = await enviar(`/associacoes/m/${token}/documentos`, fd);
    setEnviando(false);
    if (!r.ok) { setErro(r.erro ?? 'Não foi possível enviar. Tente de novo.'); setOk(false); return; }
    setErro(null); setOk(true); setArquivo(null);
    onEstado(r.json as Estado);
  };
  return (
    <Card className="p-4" data-contract="enviar-documento">
      <form onSubmit={mandar}>
        <Stack gap={3}>
          <Text size="lg" weight="semibold">Enviar um documento</Text>
          <Stack gap={1}>
            <Label htmlFor="doc-tipo" className="text-base">O que é</Label>
            <Select value={tipo} onValueChange={setTipo}>
              <SelectTrigger id="doc-tipo" className="min-h-11 text-base" aria-label="O que é"><SelectValue placeholder="Escolha" /></SelectTrigger>
              <SelectContent>{tipos.map((t) => <SafeSelectItem key={t.chave} value={t.chave}>{t.nome}</SafeSelectItem>)}</SelectContent>
            </Select>
          </Stack>
          <Stack gap={1}>
            <Label htmlFor="doc-arquivo" className="text-base">Foto ou PDF</Label>
            <Input id="doc-arquivo" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" capture="environment" className="min-h-11 text-base" onChange={(e) => setArquivo(e.target.files?.[0] ?? null)} />
          </Stack>
          {erro && <Text size="base" tone="destructive" role="alert">{erro}</Text>}
          {ok && <Text size="base" tone="success" role="status">Recebido. A associação vai conferir.</Text>}
          <Button type="submit" className="min-h-11 text-base" disabled={enviando || !arquivo}><Upload className="size-5" aria-hidden="true" /> Enviar</Button>
          <Text size="sm" tone="muted">Laudo, exame e receita ficam no seu app de saúde, só com você.</Text>
        </Stack>
      </form>
    </Card>
  );
}

function RegistrarNegativa({ token, estado, onEstado }: { token: string; estado: Estado; onEstado: (e: Estado) => void }) {
  const [aberto, setAberto] = useState(false);
  const [orgao, setOrgao] = useState('');
  const [etapa, setEtapa] = useState('');
  const [cidade, setCidade] = useState('');
  const [disseram, setDisseram] = useState('');
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const salvar = async (e: FormEvent) => {
    e.preventDefault();
    const fd = new FormData();
    fd.append('orgao', orgao);
    fd.append('etapa', etapa);
    if (cidade) fd.append('cidade', cidade);
    if (disseram) fd.append('o_que_disseram', disseram);
    if (arquivo) fd.append('arquivo', arquivo);
    const r = await enviar(`/associacoes/m/${token}/negativas`, fd);
    if (!r.ok) { setErro(r.erro ?? 'Não foi possível salvar.'); return; }
    setErro(null); setAberto(false); setOrgao(''); setEtapa(''); setCidade(''); setDisseram(''); setArquivo(null);
    onEstado(r.json as Estado);
  };
  return (
    <Card className="p-4" data-contract="onde-travou">
      <Stack gap={3}>
        <Inline gap={2}><MapPin className="size-5" aria-hidden="true" /><Text size="lg" weight="semibold">Onde meu pedido travou</Text></Inline>
        <Text size="base" tone="muted">Fica só aqui, com você e a sua associação. Nunca é publicado.</Text>
        {estado.negativas.map((n) => (
          <Stack key={n.id} gap={1} className="rounded-lg border border-border p-3">
            <Text size="base" weight="medium">{n.orgao} · {n.etapa}</Text>
            <Text size="sm" tone="muted">{[n.cidade, dataBr(n.em), n.tem_documento ? 'com a negativa por escrito' : null].filter(Boolean).join(' · ')}</Text>
            {n.o_que_disseram && <Text size="base">{n.o_que_disseram}</Text>}
          </Stack>
        ))}
        {!aberto ? (
          <Button variant="outline" className="min-h-11 text-base" onClick={() => setAberto(true)}>Registrar onde travou</Button>
        ) : (
          <form onSubmit={salvar}>
            <Stack gap={3}>
              <Stack gap={1}>
                <Label htmlFor="neg-orgao" className="text-base">Onde</Label>
                <Select value={orgao} onValueChange={setOrgao}>
                  <SelectTrigger id="neg-orgao" className="min-h-11 text-base" aria-label="Onde"><SelectValue placeholder="Escolha" /></SelectTrigger>
                  <SelectContent>{Object.entries(estado.orgaos).map(([k, v]) => <SafeSelectItem key={k} value={k}>{v}</SafeSelectItem>)}</SelectContent>
                </Select>
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="neg-etapa" className="text-base">Em que parte</Label>
                <Select value={etapa} onValueChange={setEtapa}>
                  <SelectTrigger id="neg-etapa" className="min-h-11 text-base" aria-label="Em que parte"><SelectValue placeholder="Escolha" /></SelectTrigger>
                  <SelectContent>{Object.entries(estado.etapas).map(([k, v]) => <SafeSelectItem key={k} value={k}>{v}</SafeSelectItem>)}</SelectContent>
                </Select>
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="neg-cidade" className="text-base">Cidade (opcional)</Label>
                <Input id="neg-cidade" className="min-h-11 text-base" value={cidade} onChange={(e) => setCidade(e.target.value)} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="neg-disseram" className="text-base">O que disseram (opcional)</Label>
                <Textarea id="neg-disseram" rows={3} className="text-base" value={disseram} onChange={(e) => setDisseram(e.target.value)} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="neg-foto" className="text-base">Foto da negativa (opcional)</Label>
                <Input id="neg-foto" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" capture="environment" className="min-h-11 text-base" onChange={(e) => setArquivo(e.target.files?.[0] ?? null)} />
              </Stack>
              {erro && <Text size="base" tone="destructive" role="alert">{erro}</Text>}
              <Inline gap={2} wrap>
                <Button type="submit" className="min-h-11 text-base" disabled={!orgao || !etapa}>Salvar</Button>
                <Button type="button" variant="ghost" className="min-h-11 text-base" onClick={() => setAberto(false)}>Cancelar</Button>
              </Inline>
            </Stack>
          </form>
        )}
      </Stack>
    </Card>
  );
}

export default function MeusDocumentos({ token, ...inicial }: Props) {
  const [estado, setEstado] = useState<Estado>(inicial);
  return (
    <Moldura token={token} associacao={estado.associacao}>
      {estado.laudo && (
        <Card className="p-4" data-contract="laudo-situacao">
          <Stack gap={2}>
            <Inline gap={2}><HeartPulse className="size-5" aria-hidden="true" /><Text size="lg" weight="semibold">Meu laudo</Text></Inline>
            <Badge variant={estado.laudo.situacao === 'aceito' ? 'success' : 'warning'} className="w-fit text-base">Conferido: {estado.laudo.conferidos} de {estado.laudo.total}</Badge>
            {estado.laudo.motivo && <Text size="base">{estado.laudo.motivo} Peça ao médico para completar e envie de novo pelo app de saúde.</Text>}
          </Stack>
        </Card>
      )}
      <EnviarDocumento token={token} tipos={estado.tipos} onEstado={setEstado} />
      <Card className="p-4" data-contract="meus-documentos">
        <Stack gap={3}>
          <Inline gap={2}><FileText className="size-5" aria-hidden="true" /><Text size="lg" weight="semibold">O que eu enviei</Text></Inline>
          {estado.documentos.length === 0 ? <Text size="base" tone="muted">Nada enviado ainda.</Text> : estado.documentos.map((d) => {
            const s = SITUACAO[d.situacao] ?? { rotulo: 'Recebido', variante: 'neutral' as const };
            return (
              <Stack key={d.id} gap={1} className="rounded-lg border border-border p-3">
                <Inline justify="between" gap={2} wrap>
                  <Text size="base" weight="medium">{d.nome}</Text>
                  <Badge variant={s.variante} className="text-sm">{s.rotulo}</Badge>
                </Inline>
                <Text size="sm" tone="muted">Enviado em {dataBr(d.enviado_em)}</Text>
                {d.recusa_motivo && <Text size="base">Motivo: {d.recusa_motivo}</Text>}
              </Stack>
            );
          })}
        </Stack>
      </Card>
      <RegistrarNegativa token={token} estado={estado} onEstado={setEstado} />
    </Moldura>
  );
}
