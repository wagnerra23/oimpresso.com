/**
 * Automação e IA da gráfica (US-COMVIS-056..061). Tudo vem pronto do servidor e nada sai para o cliente: o texto de
 * retorno é para a pessoa copiar, a IA que revisa a arte só aponta e a que lê o pedido só preenche a calculadora.
 */
import { useEffect, useState, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { BellRing, Check, Copy, Layers, Sparkles } from 'lucide-react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import useLimiteDaIa from '@/Hooks/useLimiteDaIa';
import { chamar, type AgirNoPainel } from './chamarDaGrafica';

export interface DadosDaAutomacao {
  avisos: { tipo: string; texto: string; os_id: number | null }[];
  aprendido: { m2_por_dia: number | null; dias: number };
  juntar: { trocas_hoje: number; trocas: number; ordem: { item_id: number; numero: string; descricao: string; material: string | null }[] } | null;
  retornos: { orcamento_id: number; numero: string; cliente: string | null; dias: number; total: number; texto: string }[];
}
export interface ArteRevisada { legivel: boolean; erros: { trecho: string; sugestao: string; motivo: string }[] }
export interface PecaLida { descricao: string; largura_m: number | null; altura_m: number | null; quantidade: number; material_id: number | null }

const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const num = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 1 });

function Cartao({ contrato, icone, titulo, children }: { contrato: string; icone: ReactNode; titulo: string; children: ReactNode }) {
  return (
    <Card data-contract={contrato}>
      <CardHeader><CardTitle className="text-sm font-medium"><Inline gap={2}>{icone} {titulo}</Inline></CardTitle></CardHeader>
      <CardContent><Stack gap={3}>{children}</Stack></CardContent>
    </Card>
  );
}

export function PrecisaDeAtencao({ d, m2PorDia, podeCadastrar, ocupado, agir }: { d: DadosDaAutomacao; m2PorDia: number | null; podeCadastrar: boolean; ocupado: boolean; agir: AgirNoPainel }) {
  const [verOrdem, setVerOrdem] = useState(false);
  const novo = d.aprendido.m2_por_dia;
  return (
    <>
      <Cartao contrato="avisos" icone={<BellRing className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Precisa de atenção">
        {d.avisos.length === 0 ? <p className="text-sm text-muted-foreground">Nada fora do normal hoje.</p> : (
          <ul className="divide-y divide-border">
            {d.avisos.map((a) => (
              <li key={a.texto} className="py-2 text-sm">
                {a.os_id === null ? a.texto : <Link href={`/comunicacao-visual/ordens/${a.os_id}`} className="underline-offset-2 hover:underline">{a.texto}</Link>}
              </li>
            ))}
          </ul>
        )}
        {novo !== null && novo !== m2PorDia && (
          <Inline wrap gap={2} data-contract="aprendido" className="text-sm">
            <span>Nos últimos 30 dias a gráfica imprimiu {num(novo)} m² por dia trabalhado; a previsão usa {m2PorDia === null ? 'nenhum número' : `${num(m2PorDia)} m²`}.</span>
            {podeCadastrar && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => agir(() => chamar('PUT', 'recursos/painel_producao/ajustes', { m2_por_dia: novo }), ['fila', 'm2PorDia', 'automacao'])}>Usar {num(novo)} m²</Button>}
          </Inline>
        )}
        {d.juntar && (
          <Stack gap={2} data-contract="juntar">
            <Inline wrap gap={2} className="text-sm">
              <Layers className="h-4 w-4 text-primary" aria-hidden="true" />
              <span>Juntando o mesmo material dá para trocar de bobina {d.juntar.trocas} {d.juntar.trocas === 1 ? 'vez' : 'vezes'} em vez de {d.juntar.trocas_hoje}, sem atrasar ninguém.</span>
              <Button type="button" size="sm" variant="ghost" aria-expanded={verOrdem} onClick={() => setVerOrdem(!verOrdem)}>{verOrdem ? 'Fechar' : 'Ver a ordem'}</Button>
            </Inline>
            {verOrdem && <ol className="list-inside list-decimal text-sm text-muted-foreground">{d.juntar.ordem.map((p) => <li key={p.item_id}>{p.numero}, {p.descricao}{p.material && `, ${p.material}`}</li>)}</ol>}
          </Stack>
        )}
      </Cartao>
      {d.retornos.length > 0 && (
        <Cartao contrato="retornos" icone={<Sparkles className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Orçamentos sem resposta">
          <ul className="divide-y divide-border">
            {d.retornos.map((r) => (
              <li key={r.orcamento_id} className="py-2 text-sm">
                <Stack gap={1}>
                  <Inline wrap gap={2}>
                    <span className="font-medium">{r.cliente ?? 'Sem cliente'}</span>
                    <span className="text-muted-foreground">{r.numero}, {brl(r.total)}, há {r.dias} dias</span>
                    <span className="ml-auto"><Copiar texto={r.texto} rotulo={`Copiar o texto do ${r.numero}`} /></span>
                  </Inline>
                  <p className="text-muted-foreground">{r.texto}</p>
                </Stack>
              </li>
            ))}
          </ul>
        </Cartao>
      )}
    </>
  );
}

function Copiar({ texto, rotulo }: { texto: string; rotulo: string }) {
  const [copiado, setCopiado] = useState(false);
  return (
    <Button type="button" size="sm" variant="outline" aria-label={rotulo} onClick={() => void navigator.clipboard.writeText(texto).then(() => setCopiado(true), () => setCopiado(false))}>
      {copiado ? <Check className="mr-1 h-4 w-4" aria-hidden="true" /> : <Copy className="mr-1 h-4 w-4" aria-hidden="true" />} {copiado ? 'Copiado' : 'Copiar'}
    </Button>
  );
}

/** O botão apagado diz por quê; quem decide é o servidor. */
function SemIa() {
  return <span className="text-xs text-muted-foreground">Sem IA disponível neste mês.</span>;
}

/** Embaixo do nome do arquivo na ficha da OS. */
export function TextoDaArte({ osId, arquivoId, nome, revisada, podeMudar }: { osId: number; arquivoId: number; nome: string; revisada?: ArteRevisada; podeMudar: boolean }) {
  const { parada } = useLimiteDaIa();
  const [r, setR] = useState<ArteRevisada | undefined>(revisada);
  const [lendo, setLendo] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  if (!r) {
    if (!podeMudar || !/\.(jpe?g|png|webp|pdf)$/i.test(nome)) return null;
    return (
      <Inline wrap gap={2}>
        <Button type="button" size="sm" variant="ghost" disabled={lendo || parada} onClick={() => {
          setLendo(true); setErro(null);
          chamar('POST', `os/${osId}/arquivos/${arquivoId}/revisar`).then((x) => setR(x as ArteRevisada)).catch((e: Error) => setErro(e.message)).finally(() => setLendo(false));
        }}><Sparkles className="mr-1 h-4 w-4" aria-hidden="true" /> {lendo ? 'Lendo a arte…' : 'Revisar o texto com IA'}</Button>
        {parada && <SemIa />}
        {erro && <span role="alert" className="text-xs text-destructive">{erro}</span>}
      </Inline>
    );
  }
  if (!r.legivel) return <p className="text-xs text-muted-foreground">A IA não conseguiu ler o texto desta arte.</p>;
  if (r.erros.length === 0) return <Badge variant="success" className="ml-2">Texto sem erro à vista</Badge>;
  return (
    <ul data-contract="texto-da-arte" className="text-xs text-warning-fg">
      {r.erros.map((e) => <li key={e.trecho}>“{e.trecho}” deveria ser “{e.sugestao}” ({e.motivo})</li>)}
    </ul>
  );
}

/** Preço do meio dos trabalhos parecidos, ao lado do preço da peça. Só informa. */
export function PrecoParecido({ materialId, area }: { materialId: number | null; area: number }) {
  const [p, setP] = useState<{ trabalhos: number; meio: number; menor: number; maior: number } | null>(null);
  useEffect(() => {
    setP(null);
    if (materialId === null || !(area > 0)) return;
    let vale = true;
    const espera = setTimeout(() => {
      chamar('GET', `preco-parecido?material_id=${materialId}&area=${area}`).then((r) => { if (vale) setP((r as { parecido: typeof p }).parecido); }).catch(() => undefined);
    }, 600);
    return () => { vale = false; clearTimeout(espera); };
  }, [materialId, area]);
  if (!p) return null;
  return <p data-contract="preco-parecido" className="text-xs text-muted-foreground">Em {p.trabalhos} trabalhos parecidos você cobrou {brl(p.meio)} por m² (de {brl(p.menor)} a {brl(p.maior)}).</p>;
}

/** Cola o pedido ou manda foto; a calculadora recebe as peças para a pessoa conferir. */
export function LerPedido({ receber, ouvir = false }: { receber: (pecas: PecaLida[], prazo: string | null) => void; ouvir?: boolean }) {
  const { parada } = useLimiteDaIa();
  const [aberto, setAberto] = useState(false);
  const [texto, setTexto] = useState('');
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [lendo, setLendo] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  if (!aberto) {
    return (
      <Inline wrap gap={2}>
        <Button type="button" size="sm" variant="outline" disabled={parada} onClick={() => setAberto(true)}><Sparkles className="mr-1 h-4 w-4" aria-hidden="true" /> Ler o pedido do cliente</Button>
        {parada && <SemIa />}
      </Inline>
    );
  }

  function escutar(audio: File | undefined) {
    if (!audio) return;
    const corpo = new FormData();
    corpo.append('audio', audio);
    setLendo(true);
    setErro(null);
    chamar('POST', 'ia/ouvir', corpo).then((r) => setTexto((t) => [t.trim(), (r as { texto: string }).texto].filter(Boolean).join('\n')))
      .catch((e: Error) => setErro(e.message)).finally(() => setLendo(false));
  }

  function ler() {
    const corpo = new FormData();
    if (texto.trim()) corpo.append('texto', texto);
    if (arquivo) corpo.append('arquivo', arquivo);
    setLendo(true);
    setErro(null);
    chamar('POST', 'orcamentos/ler-pedido', corpo).then((r) => {
      const { pecas, prazo } = r as { pecas: PecaLida[]; prazo: string | null };
      receber(pecas, prazo);
      setAberto(false); setTexto(''); setArquivo(null);
    }).catch((e: Error) => setErro(e.message)).finally(() => setLendo(false));
  }
  return (
    <Stack gap={3} className="w-full rounded-lg border bg-muted/30 p-4" data-contract="ler-pedido">
      <Stack gap={1}><Label htmlFor="pedido-texto">Cole a mensagem do cliente</Label><Textarea id="pedido-texto" rows={4} maxLength={5000} value={texto} onChange={(e) => setTexto(e.target.value)} /></Stack>
      <Stack gap={1}><Label htmlFor="pedido-arquivo">Ou mande foto ou PDF</Label><Input id="pedido-arquivo" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" onChange={(e) => setArquivo(e.target.files?.[0] ?? null)} /></Stack>
      {ouvir && <Stack gap={1}><Label htmlFor="pedido-audio">Ou fale o pedido</Label><Input id="pedido-audio" type="file" accept="audio/*" capture disabled={lendo} onChange={(e) => escutar(e.target.files?.[0])} /></Stack>}
      {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
      <Inline gap={2}>
        <Button type="button" size="sm" disabled={lendo || (!texto.trim() && !arquivo)} onClick={ler}>{lendo ? 'Lendo…' : 'Preencher as peças'}</Button>
        <Button type="button" size="sm" variant="ghost" disabled={lendo} onClick={() => setAberto(false)}>Voltar</Button>
      </Inline>
    </Stack>
  );
}
