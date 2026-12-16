// Producao/Apontamento — celular do operador (PWA), thread 04 + E04 do playbook PCP.
// Forma: prototipo-ui/cowork/Wagner/producao-cv-campo.jsx (Apontamento) + alvo
// governance/design/targets/producao--apontamento--index-390. A moldura de celular e o texto
// explicativo do protótipo são andaime da demonstração: aqui o aparelho É o do operador.
// A regra mora no ApontamentoOperadorService; a tela só mostra, lê o QR e envia com chave.
// Onda E (2026-12-14): a etapa mostra o número da OS e o cliente como o Quadro ("OP 57 · Cliente", UC-PCAPA-03); botão
// que envia fica ocupado até a resposta, para o toque duplo não concluir duas vezes (UC-PCAPA-04); câmera negada ou
// ausente vira aviso em vez de botão morto (UC-PCAPA-05); carga que falha vira estado de erro (UC-PCAPA-06).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useCallback, useEffect, useId, useState } from 'react';
import { toast } from 'sonner';
import { PageHeader } from '@/Components/PageHeader';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import '../../../../../../../resources/css/cowork-producao-bundle.css';
import { agoraIso, enviar, esvaziar, novaChave, pendentes } from './_lib/fila';
import { quantidadeBr as br, quantidadeParaEnvio } from './_lib/quantidade';
import { avisoDaCamera } from './_lib/camera';
import { useUmPorVez } from './_lib/umPorVez';
import ErroAoCarregar from '../_components/ErroAoCarregar';
import { useFalhaDoDeferido } from '../_lib/falhaDoDeferido';

interface Etapa { id: number; os_tipo: string; os_id: number; numero: string; cliente: string | null; posto: string | null; tipo_custo: string | null; inicio_previsto: string; status: string }
interface Aberto { id: number; posto_id: number; programacao_id: number | null; os_tipo: string | null; os_id: number | null; numero: string; cliente: string | null; posto: string | null; tipo_custo: string; desde: string }
interface Rodando { pessoa: Aberto | null; maquinas: Aberto[]; ponto: { entrada: string | null; saida: string | null } | null }
interface Lote { id: number; lote: string | null; saldo: string; recebido_em: string }
interface Material { variation_id: number; nome: string; unidade: string | null; previsto: string | null; apontado: string; lotes: Lote[] }
interface Motivo { id: number; posto_id: number; nome: string }
// UC-PCAPA-01: a arte que vale da OS (a última aprovada pelo cliente); `aguardando` = pediu e nenhuma foi aprovada ainda.
interface Arte { estado: 'aprovada' | 'aguardando'; arquivo: string | null; versao: number | null; aprovada_em: string | null }
interface Props { operador: { id: number; nome: string }; etapas?: Etapa[]; rodando?: Rodando; motivos?: Motivo[]; motivos_refugo?: Motivo[]; materiais?: Record<number, Material[]>; artes?: Record<number, Arte> }
type Apontar = (url: string, corpo?: Record<string, unknown>) => Promise<boolean>;

const DEFERIDAS = ['etapas', 'rodando', 'motivos', 'motivos_refugo', 'materiais', 'artes'];

const hms = (s: number) => [Math.floor(s / 3600), Math.floor(s / 60) % 60, s % 60].map((n) => String(n).padStart(2, '0')).join(':');

function Cronometro({ desde }: { desde: string }) {
  const [seg, setSeg] = useState(0);
  useEffect(() => {
    const calc = () => setSeg(Math.max(0, Math.floor((Date.now() - new Date(desde).getTime()) / 1000)));
    calc();
    const t = setInterval(calc, 1000);
    return () => clearInterval(t);
  }, [desde]);
  return <div role="timer" aria-live="off" aria-label={`Tempo apontado ${hms(seg)}`} className="pcv-crono is-on">{hms(seg)}</div>;
}

export default function ApontamentoIndex({ operador, etapas, motivos = [], motivos_refugo: motivosRefugo = [], materiais = {}, artes = {} }: Props) {
  // `motivos` e `motivos_refugo` são deferidos junto com `rodando`; antes de chegar, pausa e refugo ficam desabilitados.
  const [codigo, setCodigo] = useState('');
  const [aviso, setAviso] = useState<string | null>(null);
  const [naFila, setNaFila] = useState(() => pendentes(operador.id));
  // UC-PCAPA-04: enquanto um apontamento vai e volta, os botões que gravam ficam ocupados (o toque duplo
  // geraria outra chave e o servidor recusaria a segunda conclusão com erro na cara do operador).
  const { ocupado, umPorVez } = useUmPorVez();
  const { falhou, tentarDeNovo } = useFalhaDoDeferido(DEFERIDAS, etapas === undefined);
  const recarregar = useCallback(() => router.reload({ only: ['etapas', 'rodando', 'materiais', 'artes'] }), []);

  const sincronizar = useCallback(async () => {
    const n = await esvaziar(operador.id, (j) => toast.error(String(j.mensagem ?? 'Um apontamento guardado foi recusado.')));
    setNaFila(pendentes(operador.id));
    if (n > 0) recarregar();
  }, [operador.id, recarregar]);

  useEffect(() => {
    sincronizar();
    window.addEventListener('online', sincronizar);
    return () => window.removeEventListener('online', sincronizar);
  }, [sincronizar]);

  function apontar(url: string, corpo: Record<string, unknown> = {}): Promise<boolean> {
    return umPorVez(async () => {
      const r = await enviar(operador.id, { url, body: { ...corpo, chave: novaChave(), momento: agoraIso() } });
      if (r.ok === 'fila') { setNaFila(pendentes(operador.id)); toast('Sem internet: guardado no celular, envia quando voltar.'); return true; }
      if (!r.ok) { toast.error(String(r.json.mensagem ?? 'Não foi possível apontar.')); return false; }
      recarregar();
      return true;
    }, false);
  }

  async function lerQr(texto: string) {
    // Formato do QR (EtiquetaProducao, thread 05): `…:<os_tipo>:<os_id>`; a etiqueta térmica acrescenta
    // `:e<programacao_id>`, que abre direto aquela etapa em vez de "escolha sua etapa".
    const partes = texto.trim().split(':');
    const etapaId = /^e[1-9]\d*$/.test(partes[partes.length - 1] ?? '') ? Number(partes.pop()!.slice(1)) : null;
    const [osTipo, osId] = partes.length >= 2 ? partes.slice(-2) : ['comvis_os', partes[0]];
    const r = await enviar(operador.id, { url: '/producao/apontamento/qr',
      body: { os_tipo: osTipo, os_id: Number(osId), ...(etapaId ? { programacao_id: etapaId } : {}) } });
    if (r.ok === 'fila') { setAviso('Sem internet: leia o QR de novo quando a rede voltar.'); return; }
    if (!r.ok) { setAviso(String(r.json.mensagem ?? 'QR não reconhecido.')); return; }
    const etapa = r.json.etapa as Etapa;
    if (!r.json.pode_apontar) {
      // E04 A2: etapa de outra pessoa — só informa, não grava nada.
      setAviso(`${etapa.numero} está em ${etapa.posto ?? 'outra etapa'}, com ${String(r.json.responsavel ?? 'outro responsável')}.`);
      return;
    }
    setAviso(null);
    apontar('/producao/apontamento/iniciar', { programacao_id: etapa.id });
  }

  async function lerCamera() {
    const Detector = (window as unknown as { BarcodeDetector?: new (o: object) => { detect: (v: HTMLVideoElement) => Promise<Array<{ rawValue: string }>> } }).BarcodeDetector;
    if (!Detector || !navigator.mediaDevices) { setAviso('Este navegador não lê QR pela câmera. Digite o código da etiqueta.'); return; }
    // UC-PCAPA-05: câmera negada, ocupada por outro app ou ausente rejeita a promessa; sem isto o botão não fazia nada.
    let stream: MediaStream;
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
    } catch (e) {
      setAviso(avisoDaCamera(e));
      return;
    }
    const video = document.createElement('video');
    video.srcObject = stream;
    try { await video.play(); } catch (e) { stream.getTracks().forEach((t) => t.stop()); setAviso(avisoDaCamera(e)); return; }
    const detector = new Detector({ formats: ['qr_code'] });
    for (let i = 0; i < 40; i++) {
      const achados = await detector.detect(video).catch(() => []);
      if (achados[0]) { stream.getTracks().forEach((t) => t.stop()); lerQr(achados[0].rawValue); return; }
      await new Promise((ok) => setTimeout(ok, 250));
    }
    stream.getTracks().forEach((t) => t.stop());
    setAviso('Não encontrei o QR. Tente de novo ou digite o código.');
  }

  // UC-PCAPA-06: sem rede no meio do turno, a carga falha; o que o operador já apontou segue guardado no celular.
  const erro = <ErroAoCarregar titulo="Não foi possível carregar suas etapas" tentarDeNovo={tentarDeNovo}
    detalhe="Se estiver sem internet, o que você já apontou fica guardado no celular e entra quando a rede voltar." />;

  return (
    <AppShellV2 title="Apontamento · Produção" breadcrumbItems={[{ label: 'Produção' }, { label: 'Apontamento' }]}>
      <div className="pcv-root">
        <div className="pcv-ph"><PageHeader title="Apontamento" subtitle={operador.nome} /></div>
        <div className="pcv-body">
          {naFila > 0 && <Alert><AlertTitle>{naFila} apontamento(s) guardado(s) no celular</AlertTitle><AlertDescription>Envia sozinho quando a internet voltar.</AlertDescription></Alert>}

          <section aria-label="Rodando agora" className="pcv-ap">
            <div><span className="pcv-eyebrow">{operador.nome}</span><b className="pcv-ap-t">Rodando agora</b></div>
            <Deferred data="rodando" fallback={falhou ? erro : <Skeleton className="h-24 w-full" />}>
              <RodandoAgora renderLinha={(a) => <Linha key={a.id} a={a} motivos={motivos} motivosRefugo={motivosRefugo} materiais={a.programacao_id ? materiais[a.programacao_id] ?? [] : []}
                arte={a.os_tipo === 'pcp_ordem' && a.os_id ? artes[a.os_id] : undefined} apontar={apontar} ocupado={ocupado} />} />
            </Deferred>
          </section>

          <section aria-label="Ler QR" className="pcv-scan">
            <Button className="min-h-11" onClick={() => void lerCamera()} disabled={ocupado}>Ler QR da OS</Button>
            <form className="pcv-bar" onSubmit={(e) => { e.preventDefault(); if (codigo) lerQr(codigo); }}>
              <Input aria-label="Código da etiqueta" placeholder="ou digite o código" value={codigo} onChange={(e) => setCodigo(e.target.value)} className="min-h-11" />
              <Button type="submit" variant="outline" className="min-h-11" disabled={ocupado || !codigo.trim()}>Abrir</Button>
            </form>
            {aviso && <p className="pcv-help" role="status">{aviso}</p>}
          </section>

          <section aria-label="Minhas etapas de hoje" className="pcv-ap">
            <div><b className="pcv-ap-t">Minhas etapas de hoje</b><small>na ordem da programação</small></div>
            <Deferred data="etapas" fallback={falhou ? <span /> : <Skeleton className="h-32 w-full" />}>
              <MinhasEtapas ocupado={ocupado} onIniciar={(id) => apontar('/producao/apontamento/iniciar', { programacao_id: id })} />
            </Deferred>
          </section>
        </div>
      </div>
    </AppShellV2>
  );
}

// US-COMVIS-004: tinta gasta por canal, em ml. Rótulo curto no celular; o nome inteiro vai no aria-label.
const CANAIS = [['c', 'C', 'ciano'], ['m', 'M', 'magenta'], ['y', 'Y', 'amarelo'], ['k', 'K', 'preto']] as const;
const decimal = (v: string) => v.trim().replace(',', '.'); // o serviço só aceita ponto
const nomeArquivo = (url: string) => {
  const nome = (url.split('?')[0] ?? url).split('/').filter(Boolean).pop() ?? url;
  try { return decodeURIComponent(nome); } catch { return nome; } // %-sequência inválida: mostra cru
};

function Linha({ a, motivos: todos, motivosRefugo, materiais, arte, apontar, ocupado }: { a: Aberto; motivos: Motivo[]; materiais: Material[]; motivosRefugo: Motivo[]; arte?: Arte; apontar: Apontar; ocupado: boolean }) {
  const [motivo, setMotivo] = useState('');
  const [refugando, setRefugando] = useState(false);
  const [abrirMaterial, setAbrirMaterial] = useState(false);
  const [m2, setM2] = useState('');
  const [tinta, setTinta] = useState<Record<string, string>>({});
  const motivos = todos.filter((m) => m.posto_id === a.posto_id); // E04 A4: só os do posto
  const maquina = a.tipo_custo === 'maquina';
  const usados = materiais.filter((m) => Number(m.apontado) > 0); // UC-PCAPA-02: o que já foi baixado nesta OS

  function concluir() {
    // Campos vazios não vão: no banco, NULL é "não informado", diferente de zero.
    const corpo: Record<string, string> = {};
    if (maquina && m2.trim()) corpo.m2_impresso = decimal(m2);
    if (maquina) CANAIS.forEach(([k]) => { if (tinta[k]?.trim()) corpo[`tinta_ml_${k}`] = decimal(tinta[k]); });
    apontar(`/producao/apontamento/${a.id}/concluir`, corpo);
  }

  return (
    <div className="pcv-ap">
      <div><span className="pcv-eyebrow">{maquina ? 'Máquina' : 'Você'} · {a.numero}{a.cliente ? ` · ${a.cliente}` : ''}</span><b className="pcv-ap-t">{a.posto ?? 'Etapa'}</b></div>
      <Cronometro desde={a.desde} />
      {/* UC-PCAPA-01 · forma `.pcv-ap-arq` do protótipo (producao-cv-campo.jsx): abre a versão aprovada, não uma prova antiga. */}
      {arte && (
        <div className="pcv-ap-arq">
          <FileText aria-hidden="true" size={16} />
          <div>
            {arte.estado === 'aprovada' && arte.arquivo
              ? <a href={arte.arquivo} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center font-semibold underline">{arte.versao ? `v${arte.versao} · ` : ''}{nomeArquivo(arte.arquivo)}</a>
              : <b>Sem arte aprovada</b>}
            <small>{arte.estado === 'aprovada' ? 'versão aprovada pelo cliente' : 'a etapa espera a aprovação do cliente'}</small>
          </div>
        </div>
      )}
      {usados.length > 0 && (
        <p className="pcv-help">Material usado: {usados.map((m) => `${m.nome} ${br(m.apontado)}${m.unidade ? ` ${m.unidade}` : ''}`).join(' · ')}</p>
      )}
      {maquina && (
        <Stack gap={2} asChild><fieldset>
            <legend className="pcv-help">Produção da etapa (opcional, vai junto ao concluir)</legend>
            <Stack gap={1} asChild><label htmlFor={`ap-m2-${a.id}`} className="text-sm">
              m² impresso
              <Input id={`ap-m2-${a.id}`} inputMode="decimal" placeholder="ex.: 12,5" value={m2} onChange={(e) => setM2(e.target.value)} className="min-h-11" />
            </label></Stack>
            <span className="text-sm">Tinta (ml)</span>
            <Grid cols={4} gap={2}>
              {CANAIS.map(([k, rotulo, nome]) => (
                <Stack key={k} gap={1} asChild><label className="text-sm">
                  {rotulo}
                  <Input inputMode="decimal" aria-label={`Tinta ${nome} em ml`} value={tinta[k] ?? ''}
                    onChange={(e) => setTinta((t) => ({ ...t, [k]: e.target.value }))} className="min-h-11" />
                </label></Stack>
              ))}
            </Grid>
        </fieldset></Stack>
      )}
      <div className="pcv-bar">
        <Select value={motivo || undefined} onValueChange={setMotivo} disabled={!motivos.length}>
          <SelectTrigger aria-label="Motivo da pausa" className="min-h-11 min-w-48">
            <SelectValue placeholder={motivos.length ? 'Motivo da pausa' : 'Sem motivos cadastrados no posto'} />
          </SelectTrigger>
          <SelectContent>
            {/* Valor vazio quebra o Radix Select (§5 2026-06-29): só motivo com id. */}
            {motivos.filter((m) => m.id).map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.nome}</SelectItem>)}
          </SelectContent>
        </Select>
        <Button className="min-h-11" variant="outline" disabled={!motivo || ocupado} onClick={() => apontar(`/producao/apontamento/${a.id}/pausar`, { motivo_id: Number(motivo) })}>Pausar</Button>
        <Button className="min-h-11" onClick={concluir} disabled={ocupado} aria-busy={ocupado}>{ocupado ? 'Enviando…' : 'Concluir etapa'}</Button>
        {/* US-PCP-027 · UC-FLX-16: refugo só na etapa programada (o endpoint exige a etapa). Forma: `.pcv-ap-ref` do protótipo. */}
        {a.programacao_id !== null && !refugando && (
          <button type="button" className="pcv-ap-ref px-3" onClick={() => setRefugando(true)}>Registrar refugo</button>
        )}
        {a.programacao_id !== null && <Button className="min-h-11" variant="outline" aria-expanded={abrirMaterial} onClick={() => setAbrirMaterial((v) => !v)}>Material</Button>}
      </div>
      {abrirMaterial && a.programacao_id !== null && (
        <FormMaterial materiais={materiais} onEnviar={async (corpo) => { if (await apontar('/producao/apontamento/material', { programacao_id: a.programacao_id, ...corpo })) setAbrirMaterial(false); }} />
      )}
      {refugando && a.programacao_id !== null && (
        <FormRefugo programacaoId={a.programacao_id} motivos={motivosRefugo.filter((m) => m.posto_id === a.posto_id)}
          apontar={apontar} fechar={() => setRefugando(false)} />
      )}
    </div>
  );
}

// US-PCP-021 · UC-FLX-18: material consumido na etapa, com o rolo (lote) de onde saiu. Sem rolo, a baixa
// segue o método da empresa. Quem confere material, rolo e saldo é o servidor; a tela só oferece o que ele aceitaria.
function FormMaterial({ materiais, onEnviar }: { materiais: Material[]; onEnviar: (corpo: Record<string, unknown>) => void }) {
  const [vid, setVid] = useState('');
  const [qtd, setQtd] = useState('');
  const [lote, setLote] = useState('auto');
  const material = materiais.find((m) => String(m.variation_id) === vid);
  const quantidade = quantidadeParaEnvio(qtd);
  if (!materiais.length) return <p className="pcv-help">Nenhum material previsto para esta OS.</p>;
  return (
    <form className="pcv-bar" aria-label="Apontar material"
      onSubmit={(e) => { e.preventDefault(); if (!material || !quantidade) return; onEnviar({ variation_id: material.variation_id, quantidade, ...(lote !== 'auto' ? { lote_id: Number(lote) } : {}) }); }}>
      <Select value={vid || undefined} onValueChange={(v) => { setVid(v); setLote('auto'); }}>
        <SelectTrigger aria-label="Material" className="min-h-11 min-w-48"><SelectValue placeholder="Material" /></SelectTrigger>
        <SelectContent>
          {materiais.filter((m) => m.variation_id).map((m) => (
            <SelectItem key={m.variation_id} value={String(m.variation_id)}>{m.nome}{m.previsto ? ` · previsto ${br(m.previsto)}` : ''}</SelectItem>
          ))}
        </SelectContent>
      </Select>
      <Input aria-label="Quantidade" inputMode="decimal" placeholder={`Quantidade${material?.unidade ? ` (${material.unidade})` : ''}`} value={qtd}
        onChange={(e) => setQtd(e.target.value)} className="min-h-11 w-32" />
      <Select value={lote} onValueChange={setLote} disabled={!material}>
        <SelectTrigger aria-label="Rolo" className="min-h-11 min-w-48"><SelectValue placeholder="Rolo" /></SelectTrigger>
        <SelectContent>
          <SelectItem value="auto">Rolo mais antigo (automático)</SelectItem>
          {(material?.lotes ?? []).filter((l) => l.id).map((l) => (
            <SelectItem key={l.id} value={String(l.id)}>{l.lote ?? `Rolo ${l.id}`} · saldo {br(l.saldo)} · {l.recebido_em.split('-').reverse().join('/')}</SelectItem>
          ))}
        </SelectContent>
      </Select>
      <Button type="submit" className="min-h-11" disabled={!material || !quantidade}>{quantidade && material ? `Baixar ${br(quantidade)}${material.unidade ? ` ${material.unidade}` : ''}` : 'Baixar'}</Button>
    </form>
  );
}

function FormRefugo({ programacaoId, motivos, apontar, fechar }: { programacaoId: number; motivos: Motivo[]; apontar: Apontar; fechar: () => void }) {
  const id = useId();
  const [motivo, setMotivo] = useState('');
  const [quantidade, setQuantidade] = useState('');
  const [retrabalho, setRetrabalho] = useState(false);
  const [enviando, setEnviando] = useState(false);
  // O servidor aceita ponto e até 4 casas; o operador digita com vírgula.
  const qtd = quantidade.trim().replace(',', '.');
  const valida = /^\d{1,14}(\.\d{1,4})?$/.test(qtd) && Number(qtd) > 0;

  async function registrar(e: React.FormEvent) {
    e.preventDefault();
    if (!motivo || !valida) return;
    setEnviando(true);
    const ok = await apontar('/producao/apontamento/refugo', { programacao_id: programacaoId, motivo_id: Number(motivo), quantidade: qtd, retrabalho });
    setEnviando(false);
    if (ok) { toast.success('Refugo registrado.'); fechar(); }
  }

  return (
    <form aria-label="Registrar refugo" className="pcv-ap" onSubmit={registrar}>
      <Select value={motivo || undefined} onValueChange={setMotivo} disabled={!motivos.length}>
        <SelectTrigger aria-label="Motivo do refugo" className="min-h-11">
          <SelectValue placeholder={motivos.length ? 'Motivo do refugo' : 'Sem motivos de refugo cadastrados no posto'} />
        </SelectTrigger>
        <SelectContent>
          {/* Valor vazio quebra o Radix Select (§5 2026-06-29): só motivo com id. */}
          {motivos.filter((m) => m.id).map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.nome}</SelectItem>)}
        </SelectContent>
      </Select>
      <Input aria-label="Peças refugadas" placeholder="Peças refugadas" inputMode="decimal" value={quantidade}
        onChange={(e) => setQuantidade(e.target.value)} className="min-h-11" />
      <Inline gap={3} asChild><label htmlFor={`${id}-retrabalho`} className="min-h-11 cursor-pointer">
        <Checkbox id={`${id}-retrabalho`} checked={retrabalho} onCheckedChange={(v) => setRetrabalho(v === true)} />
        <span>Mandar para retrabalho</span>
      </label></Inline>
      <div className="pcv-bar">
        <Button type="button" variant="outline" className="min-h-11" onClick={fechar}>Cancelar</Button>
        <Button type="submit" className="min-h-11" disabled={!motivo || !valida || enviando}>Registrar refugo</Button>
      </div>
    </form>
  );
}

function RodandoAgora({ renderLinha }: { renderLinha: (a: Aberto) => React.ReactNode }) {
  const r = (usePage().props as unknown as Props).rodando;
  const abertos = r ? [r.pessoa, ...r.maquinas].filter((a): a is Aberto => !!a) : [];
  return (
    <>
      {r?.ponto && <p className="pcv-help">Ponto: entrada {r.ponto.entrada ?? '—'}{r.ponto.saida ? ` · saída ${r.ponto.saida}` : ' · presente'}</p>}
      {abertos.length ? abertos.map(renderLinha) : <p className="pcv-vazio">Nada rodando. Leia o QR da OS ou escolha uma etapa abaixo.</p>}
    </>
  );
}

function MinhasEtapas({ onIniciar, ocupado }: { onIniciar: (id: number) => void; ocupado: boolean }) {
  const etapas = (usePage().props as unknown as Props).etapas ?? [];
  if (!etapas.length) return <p className="pcv-vazio">Nenhuma etapa sua hoje. Quando o PCP programar, ela aparece aqui.</p>;
  return (
    <ul className="pcv-minhas">
      {etapas.map((e) => (
        <li key={e.id}>
          <button type="button" disabled={ocupado} onClick={() => onIniciar(e.id)} aria-label={`${e.numero}${e.cliente ? ` · ${e.cliente}` : ''} · ${e.posto ?? ''} · ${e.status === 'iniciada' ? 'retomar' : 'iniciar'}`}>
            <b className="mono">{e.numero}</b><span>{e.posto ?? '—'}{e.cliente ? ` · ${e.cliente}` : ''}</span><small>{e.inicio_previsto} · {e.status === 'iniciada' ? 'em andamento' : 'a iniciar'}</small>
          </button>
        </li>
      ))}
    </ul>
  );
}
