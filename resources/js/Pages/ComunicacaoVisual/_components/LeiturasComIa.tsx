/**
 * As leituras com IA (US-COMVIS-078): cada botão diz quanto usa antes de usar, some a ação quando o limite da empresa acaba
 * e devolve o resultado para a pessoa conferir. Nada é gravado sem ela.
 */
import { useState, type ReactNode } from 'react';
import { Sparkles } from 'lucide-react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import useLimiteDaIa from '@/Hooks/useLimiteDaIa';
import { CampoRotulado, Recusa } from './campo';
import { API, ate3Casas, chamar, medidaDigitada } from '../_lib/campo';
import { Painelzinho, Texto } from './Formulario';

/** Usa a IA e guarda só o resultado: diferente do `useAcao`, não recarrega a tela, porque nada mudou nela. */
function useLeitura<T>() {
  const [lendo, setLendo] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const [lido, setLido] = useState<T | null>(null);
  async function ler(f: () => Promise<T>) {
    setLendo(true); setErro(null); setLido(null);
    try { setLido(await f()); } catch (e) { setErro(e instanceof Error ? e.message : 'A IA não respondeu.'); } finally { setLendo(false); }
  }
  return { lendo, erro, lido, setLido, ler };
}

export function CustoDaIa({ usos = 1 }: { usos?: number }) {
  const { respostas, franquia, parada } = useLimiteDaIa();
  const quanto = usos === 1 ? '1 resposta' : `${usos} respostas`;
  if (franquia === null) return <p className="text-xs text-muted-foreground">A sua empresa ainda não tem limite de IA definido.</p>;
  if (parada) return <p className="text-xs text-muted-foreground">O limite de IA deste mês acabou: {respostas} de {franquia}.</p>;
  return <p className="text-xs text-muted-foreground">Usa {quanto} da IA. Restam {Math.max(0, franquia - respostas)} de {franquia} neste mês.</p>;
}

function Arquivo({ rotulo, aceita, nome, onEscolher }: { rotulo: string; aceita: string; nome: string | null; onEscolher: (f: File) => void }) {
  return (
    <Inline wrap gap={2}>
      <label className="inline-flex h-9 w-fit cursor-pointer items-center rounded-md border border-border px-3 text-sm">{rotulo}
        <input type="file" accept={aceita} className="sr-only" aria-label={rotulo} onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) onEscolher(f); }} />
      </label>
      {nome && <span className="text-sm text-muted-foreground">{nome}</span>}
    </Inline>
  );
}

function Moldura({ titulo, children }: { titulo: string; children: ReactNode }) {
  const [aberta, setAberta] = useState(false);
  return aberta ? (
    <Stack gap={3} className="rounded-lg border bg-muted/30 p-4"><Inline justify="between"><span className="text-sm font-medium">{titulo}</span><Button type="button" size="sm" variant="ghost" onClick={() => setAberta(false)}>Fechar</Button></Inline>{children}</Stack>
  ) : <div><Button type="button" size="sm" variant="outline" onClick={() => setAberta(true)}><Sparkles size={14} aria-hidden /> {titulo}</Button></div>;
}

const form = (c: Record<string, string | File | null>) => { const d = new FormData(); Object.entries(c).forEach(([k, v]) => { if (v) d.append(k, v); }); return d; };
const IMAGEM = 'image/jpeg,image/png,image/webp';

export interface MedidaLida { largura_m: number; altura_m: number; area_m2: number; confianca: string; como: string }
export function MedirPelaFoto({ onUsar }: { onUsar: (m: MedidaLida, area: string) => void }) {
  const { parada } = useLimiteDaIa();
  const { lendo, erro, lido, setLido, ler } = useLeitura<MedidaLida>();
  const [foto, setFoto] = useState<File | null>(null);
  const [f, setF] = useState({ area: '', regua: 'porta', tamanho: '2,10' });
  return (
    <Moldura titulo="Estimar a medida pela foto">
      <Painelzinho nome="Estimar a medida pela foto" enviar={lendo ? 'Lendo a foto' : 'Estimar'} ocupado={lendo || parada} pronto={foto !== null && f.area.trim() !== '' && f.regua.trim() !== '' && medidaDigitada(f.tamanho) > 0}
        onEnviar={() => void ler(() => chamar<MedidaLida>('POST', `${API}/ia/medida`, form({ foto, area: f.area, referencia: f.regua, tamanho_m: String(medidaDigitada(f.tamanho)) })))}>
        <Arquivo rotulo="Escolher a foto" aceita={IMAGEM} nome={foto?.name ?? null} onEscolher={(x) => { setFoto(x); setLido(null); }} />
        <Inline wrap gap={3}><Texto id="mf-area" rotulo="O que medir" valor={f.area} onMudar={(v) => setF({ ...f, area: v })} maxLength={200} placeholder="A testeira acima da porta" /><Texto id="mf-regua" rotulo="Algo de tamanho conhecido na foto" valor={f.regua} onMudar={(v) => setF({ ...f, regua: v })} maxLength={120} /><Texto id="mf-tam" rotulo="Tamanho dele (m)" valor={f.tamanho} onMudar={(v) => setF({ ...f, tamanho: v })} inputMode="decimal" className="w-24" /></Inline>
        <CustoDaIa />
      </Painelzinho>
      <Recusa titulo="A leitura não saiu" erro={erro} />
      {lido && (
        <Stack gap={2} role="status">
          <p className="text-sm">Perto de <b>{ate3Casas(lido.largura_m)} × {ate3Casas(lido.altura_m)} m</b>, confiança {({ media: 'média' } as Record<string, string>)[lido.confianca] ?? lido.confianca}. {lido.como}</p>
          <p className="text-sm text-muted-foreground">É só estimativa: o orçamento sai com esse aviso, e a produção só começa depois de medir no local.</p>
          <div><Button type="button" size="sm" onClick={() => { onUsar(lido, f.area); setLido(null); }}>Usar no orçamento</Button></div>
        </Stack>
      )}
    </Moldura>
  );
}

export interface RelatorioLido { transcricao: string | null; resumo: string; medidas: { descricao: string; largura_m: number; altura_m: number; quantidade: number }[]; pendencias: string[] }
export function RelatorioFalado({ onUsar, onMedida }: { onUsar: (texto: string) => void; onMedida: (m: RelatorioLido['medidas'][number]) => void }) {
  const { parada } = useLimiteDaIa();
  const { lendo, erro, lido, setLido, ler } = useLeitura<RelatorioLido>();
  const [audio, setAudio] = useState<File | null>(null);
  const [texto, setTexto] = useState('');
  return (
    <Moldura titulo="Relatório pelo áudio ou texto">
      <Painelzinho nome="Relatório pelo áudio ou texto" enviar={lendo ? 'Escrevendo' : 'Montar o relatório'} ocupado={lendo || parada} pronto={audio !== null || texto.trim() !== ''} onEnviar={() => void ler(() => chamar<RelatorioLido>('POST', `${API}/ia/relatorio`, form({ audio, texto: texto.trim() || null })))}>
        <Arquivo rotulo="Gravar ou escolher o áudio" aceita="audio/*" nome={audio?.name ?? null} onEscolher={(x) => { setAudio(x); setLido(null); }} />
        <CampoRotulado id="rf-texto" rotulo="Ou escreva do seu jeito"><Textarea id="rf-texto" rows={3} maxLength={8000} value={texto} onChange={(e) => setTexto(e.target.value)} /></CampoRotulado>
        <CustoDaIa usos={audio ? 2 : 1} />
      </Painelzinho>
      <Recusa titulo="A leitura não saiu" erro={erro} />
      {lido && (
        <Stack gap={2} role="status">
          {lido.transcricao && <p className="text-xs text-muted-foreground">Ouvi: {lido.transcricao}</p>}
          <p className="whitespace-pre-wrap text-sm">{lido.resumo}</p>
          {lido.pendencias.length > 0 && <p className="text-sm">Falta: {lido.pendencias.join(', ')}.</p>}
          {lido.medidas.map((m, i) => <Inline key={i} wrap gap={2} className="text-sm"><span>{m.descricao}: {ate3Casas(m.largura_m)} × {ate3Casas(m.altura_m)} m{m.quantidade > 1 ? ` × ${m.quantidade}` : ''}</span><Button type="button" size="sm" variant="outline" onClick={() => { onMedida(m); setLido({ ...lido, medidas: lido.medidas.filter((_, n) => n !== i) }); }}>Conferi, guardar a medida</Button></Inline>)}
          <div><Button type="button" size="sm" onClick={() => onUsar([lido.resumo, lido.pendencias.length ? `Falta: ${lido.pendencias.join(', ')}.` : ''].filter(Boolean).join('\n'))}>Usar como relatório</Button></div>
        </Stack>
      )}
    </Moldura>
  );
}

export function ConferirArte({ osId }: { osId: number }) {
  const { parada } = useLimiteDaIa();
  const { lendo, erro, lido, ler } = useLeitura<{ textos: string[]; certos: string[]; avisos: string[] }>();
  const [arte, setArte] = useState<File | null>(null);
  return (
    <Moldura titulo="Conferir os textos da arte com o cadastro">
      <Arquivo rotulo="Outra imagem da arte" aceita={IMAGEM} nome={arte?.name ?? 'Vale a imagem anexada à OS'} onEscolher={setArte} />
      <CustoDaIa />
      <div><Button type="button" size="sm" disabled={lendo || parada} onClick={() => void ler(() => chamar('POST', `${API}/ia/arte/${osId}`, form({ arte })))}>{lendo ? 'Lendo a arte' : 'Conferir'}</Button></div>
      <Recusa titulo="A leitura não saiu" erro={erro} />
      {lido && (
        <Stack gap={2} role="status" className="text-sm">
          {lido.avisos.length === 0 ? <p>Telefone, nome e endereço escritos batem com o cadastro.</p> : <ul>{lido.avisos.map((a) => <li key={a} className="text-destructive">{a}</li>)}</ul>}
          {lido.certos.length > 0 && <p className="text-muted-foreground">Bate: {lido.certos.join(', ')}.</p>}
        </Stack>
      )}
    </Moldura>
  );
}

export function CompararFoto({ instalacaoId }: { instalacaoId: number }) {
  const { parada } = useLimiteDaIa();
  const { lendo, erro, lido, ler } = useLeitura<{ resultado: 'igual' | 'diferente' | 'nao_sei'; diferencas: string[] }>();
  const [arte, setArte] = useState<File | null>(null);
  const DIZ = { igual: 'A foto parece igual à arte.', diferente: 'A foto parece diferente da arte:', nao_sei: 'Não deu para comparar por esta foto. Olhe você ou tire outra.' };
  return (
    <Moldura titulo="Comparar a foto com a arte">
      <Arquivo rotulo="Outra imagem da arte" aceita={IMAGEM} nome={arte?.name ?? 'Vale a imagem anexada à OS'} onEscolher={setArte} />
      <CustoDaIa />
      <div><Button type="button" size="sm" disabled={lendo || parada} onClick={() => void ler(() => chamar('POST', `${API}/ia/instalacao/${instalacaoId}`, form({ arte })))}>{lendo ? 'Comparando' : 'Comparar'}</Button></div>
      <Recusa titulo="A leitura não saiu" erro={erro} />
      {lido && <Stack gap={1} role="status" className="text-sm"><p>{DIZ[lido.resultado]}</p>{lido.diferencas.length > 0 && <ul className="list-disc pl-5">{lido.diferencas.map((d) => <li key={d}>{d}</li>)}</ul>}</Stack>}
    </Moldura>
  );
}

export interface PlacaLida { codigo: string | null; descricao: string; texto: string | null; largura_m: number | null; altura_m: number | null; quantidade: number; material: string | null; onde: string | null }
/** A lista do edital vira ponto só depois do sim, uma placa por ponto numerado. */
export function LerEdital({ onGuardar }: { onGuardar: (p: PlacaLida[]) => Promise<boolean> }) {
  const { parada } = useLimiteDaIa();
  const { lendo, erro, lido, setLido, ler } = useLeitura<{ placas: PlacaLida[] }>();
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [fora, setFora] = useState<number[]>([]);
  const escolhidas = (lido?.placas ?? []).filter((_, i) => !fora.includes(i));
  const total = escolhidas.reduce((n, p) => n + p.quantidade, 0);
  return (
    <Moldura titulo="Ler a lista de placas do edital">
      <Arquivo rotulo="Escolher o PDF ou a imagem" aceita={`application/pdf,${IMAGEM}`} nome={arquivo?.name ?? null} onEscolher={(x) => { setArquivo(x); setLido(null); setFora([]); }} />
      <CustoDaIa />
      <div><Button type="button" size="sm" disabled={lendo || parada || arquivo === null} onClick={() => void ler(() => chamar('POST', `${API}/ia/edital`, form({ arquivo })))}>{lendo ? 'Lendo o documento' : 'Ler o documento'}</Button></div>
      <Recusa titulo="A leitura não saiu" erro={erro} />
      {lido && (
        <Stack gap={2} role="status">
          <p className="text-sm">Confira com o documento antes de guardar: a IA pode ter pulado ou trocado alguma.</p>
          <ul className="max-h-72 divide-y divide-border overflow-y-auto text-sm">{lido.placas.map((p, i) => (
            <li key={i} className={fora.includes(i) ? 'py-1 line-through opacity-60' : 'py-1'}><Inline wrap gap={2}><span className="font-medium">{[p.codigo, p.descricao].filter(Boolean).join(' · ')}</span><Badge variant="neutral">{p.quantidade}</Badge><span className="text-muted-foreground">{[p.texto && `“${p.texto}”`, p.largura_m && p.altura_m && `${ate3Casas(p.largura_m)} × ${ate3Casas(p.altura_m)} m`, p.material, p.onde].filter(Boolean).join(' · ')}</span>
              <Button type="button" size="sm" variant="ghost" className="ml-auto" onClick={() => setFora((l) => (l.includes(i) ? l.filter((x) => x !== i) : [...l, i]))}>{fora.includes(i) ? 'Voltar' : 'Tirar'}</Button></Inline></li>
          ))}</ul>
          <div><Button type="button" size="sm" disabled={lendo || total === 0 || total > 300} onClick={() => void onGuardar(escolhidas).then((ok) => { if (ok) setLido(null); })}>Guardar {total} placas previstas</Button></div>
          {total > 300 && <p className="text-sm text-destructive">São mais de 300 placas de uma vez. Tire algumas e guarde em partes.</p>}
        </Stack>
      )}
    </Moldura>
  );
}
