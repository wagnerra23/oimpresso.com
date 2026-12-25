// Documentos que a clínica emite, na aba Documentos da ficha (US-FISIO-085..090).
// Protótipo: prototipo-ui/cowork/Wagner/prototipos/fisio/DocumentosClinica.dc.html (mesma linguagem
// do ExamesReceitas.dc.html). Casos: memory/requisitos/Fisio/_telas/documentos-da-clinica.casos.md.
//
// Emitir grava no prontuário (append-only) e abre o PDF numa aba; a lista reimprime a mesma via e
// avisa o paciente pelo WhatsApp (o PDF fica no link dele, atrás do PIN). O texto de cada tipo vem
// do modelo da clínica; a tela não escreve conduta nem sugere conteúdo clínico (ADR 0437 §5).
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { FileText, KeyRound, Pencil, Plus, Printer, Send, Trash2 } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Checkbox } from '@/Components/ui/checkbox';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Textarea } from '@/Components/ui/textarea';
import { mandar } from './salvarSecao';
import { enviar as requisitar, errosDe } from '../Public/_components/portal';
import CamposDoModelo, { type CampoModelo } from './CamposDoModelo';
import { hojeLocal, relogioDaEmpresa } from '@/Lib/datetime-br';

export interface DocumentoClinica { id: number; tipo: string; titulo: string; emitido_em: string | null; profissional: string; origem: 'ficha' | 'recepcao'; hash: string }
export interface SessaoRealizada { id: number; data: string; dia: string; entrada: string; saida: string }
export interface ModeloNomeado { id: number; nome: string; texto: string; so_meu: boolean; campos: CampoModelo[] }
export interface ModeloDocumento { tipo: string; rotulo: string; texto: string; padrao: string; ajustado: boolean; campos?: CampoModelo[]; extras?: ModeloNomeado[] }
export interface SugestoesDocumento { destinos: string[]; receituario: { categoria: string; descricao: string }[]; exames: string[] }
export interface MeuCertificado { titular: string; valido_ate: string | null }
export interface OpcoesDocumentoClinica {
  tipos: Record<string, string>; categorias: Record<string, string>; variaveis: Record<string, string>;
  vias?: Record<string, string>; meu_certificado?: MeuCertificado | null;
}

interface Item { categoria: string; descricao: string; codigo: string; uso: string; via: string; dose: string; frequencia: string; duracao: string; quantidade: string }
const itemVazio = (categoria: string): Item => ({ categoria, descricao: '', codigo: '', uso: '', via: '', dose: '', frequencia: '', duracao: '', quantidade: '' });

const RECARREGAR = ['documentos_clinica', 'modelos_documento', 'sessoes_realizadas', 'sugestoes_documento'];
const CURTO: Record<string, string> = {
  comparecimento: 'Comparecimento', receituario: 'Receituário', atestado: 'Atestado', solicitacao_exames: 'Exames', encaminhamento: 'Encaminhamento',
};
const quando = (iso: string | null) => (iso ? relogioDaEmpresa(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '');

const MOTIVO_ENVIO: Record<string, string> = {
  ja_enviado_hoje: 'Este documento já foi avisado hoje. Amanhã dá para avisar de novo.',
  sem_consentimento_whatsapp: 'O paciente não autorizou mensagens pelo WhatsApp.',
  sem_telefone: 'O paciente não tem celular com WhatsApp autorizado no cadastro.',
  paciente_bloqueado: 'Paciente bloqueado: nada foi enviado.',
  portal_indisponivel: 'Não foi possível gerar o link agora. Tente de novo.',
};

function Erro({ texto }: { texto?: string }) {
  return texto ? <p className="text-xs text-destructive">{texto}</p> : null;
}

function Itens({ itens, setItens, categorias, vias, exames, erros, sugestoes }: { itens: Item[]; setItens: (i: Item[]) => void; categorias: Record<string, string>; vias: Record<string, string>; exames: boolean; erros: Record<string, string>; sugestoes: string[] }) {
  const lista = exames ? 'doc-cl-sugestoes-exames' : 'doc-cl-sugestoes-receita';
  const mudar = (n: number, campo: keyof Item, v: string) => setItens(itens.map((it, i) => (i === n ? { ...it, [campo]: v } : it)));
  const erroDo = (n: number) => ['categoria', 'descricao', 'codigo', 'via', 'dose', 'frequencia', 'duracao', 'quantidade', 'uso'].map((k) => erros[`itens.${n}.${k}`]).find(Boolean);
  return (
    <div className="flex flex-col gap-2" data-contract="fisio-doc-clinica-itens">
      <span className="text-sm">{exames ? 'Exames' : 'Prescrição'}</span>
      {/* O que a clínica já prescreveu ou pediu antes vira sugestão (sem paciente). */}
      <datalist id={lista}>{sugestoes.map((d) => <option key={d} value={d} />)}</datalist>
      <ol className="flex flex-col gap-2">
        {itens.map((it, n) => {
          const med = !exames && it.categoria === 'medicamento';
          return (
            <li key={n} className="grid gap-2 rounded-lg border border-border p-2 sm:grid-cols-[11rem_minmax(0,1fr)_auto]">
              {!exames && (
                <Select value={it.categoria} onValueChange={(v) => mudar(n, 'categoria', v)}>
                  <SelectTrigger aria-label={`Categoria do item ${n + 1}`}><SelectValue placeholder="Categoria" /></SelectTrigger>
                  <SelectContent>
                    {Object.entries(categorias).map(([v, r]) => <SafeSelectItem key={v} value={v}>{r}</SafeSelectItem>)}
                  </SelectContent>
                </Select>
              )}
              <div className={`flex flex-col gap-1 ${exames ? 'sm:col-span-2' : ''}`}>
                <Input aria-label={`Item ${n + 1}`} maxLength={200} list={lista}
                  placeholder={exames ? 'Exame' : med ? 'Medicamento, concentração e forma (ex.: dipirona 500 mg comprimido)' : 'O que (ex.: órtese, bengala, bola suíça)'}
                  value={it.descricao} onChange={(e) => mudar(n, 'descricao', e.target.value)} />
                {exames && (
                  <Input aria-label={`Código TUSS do item ${n + 1}`} maxLength={8} inputMode="numeric" className="font-mono tabular-nums sm:w-48"
                    placeholder="Código TUSS (opcional)" value={it.codigo} onChange={(e) => mudar(n, 'codigo', e.target.value.replace(/\D/g, ''))} />
                )}
                {med && (
                  // Receita estruturada (US-FISIO-086): via, dose, frequência e duração obrigatórias.
                  <div className="grid gap-1 sm:grid-cols-2" data-contract="fisio-doc-clinica-medicamento">
                    <Select value={it.via} onValueChange={(v) => mudar(n, 'via', v)}>
                      <SelectTrigger aria-label={`Via do item ${n + 1}`}><SelectValue placeholder="Via" /></SelectTrigger>
                      <SelectContent>
                        {Object.entries(vias).map(([v, r]) => <SafeSelectItem key={v} value={v}>{r}</SafeSelectItem>)}
                      </SelectContent>
                    </Select>
                    <Input aria-label={`Dose do item ${n + 1}`} maxLength={60} placeholder="Dose (ex.: 1 comprimido)" value={it.dose} onChange={(e) => mudar(n, 'dose', e.target.value)} />
                    <Input aria-label={`Frequência do item ${n + 1}`} maxLength={60} placeholder="Frequência (ex.: de 8 em 8 horas)" value={it.frequencia} onChange={(e) => mudar(n, 'frequencia', e.target.value)} />
                    <Input aria-label={`Duração do item ${n + 1}`} maxLength={60} placeholder="Duração (ex.: 5 dias)" value={it.duracao} onChange={(e) => mudar(n, 'duracao', e.target.value)} />
                    <Input aria-label={`Quantidade do item ${n + 1}`} maxLength={60} placeholder="Quantidade (opcional, ex.: 1 caixa)" value={it.quantidade} onChange={(e) => mudar(n, 'quantidade', e.target.value)} />
                  </div>
                )}
                <Input aria-label={`${med ? 'Orientação' : 'Uso'} do item ${n + 1}`} maxLength={500}
                  placeholder={exames ? 'Observação (opcional)' : med ? 'Orientação (opcional)' : 'Como usar (opcional)'}
                  value={it.uso} onChange={(e) => mudar(n, 'uso', e.target.value)} />
                <Erro texto={erroDo(n)} />
              </div>
              <Button type="button" size="sm" variant="ghost" aria-label={`Tirar o item ${n + 1}`} disabled={itens.length === 1} onClick={() => setItens(itens.filter((_, i) => i !== n))}>
                <Trash2 className="size-4" aria-hidden="true" />
              </Button>
            </li>
          );
        })}
      </ol>
      <Button type="button" size="sm" variant="outline" className="self-start" disabled={itens.length >= 20}
        onClick={() => setItens([...itens, itemVazio(exames ? '' : 'orientacao')])}>
        <Plus className="size-4" aria-hidden="true" /> Adicionar item
      </Button>
      <Erro texto={erros.itens} />
    </div>
  );
}

function Emitir({ pacienteId, crefitoDoPerfil, opcoes, sessoes, modelos, sugestoes }: { pacienteId: number; crefitoDoPerfil: string; opcoes: OpcoesDocumentoClinica; sessoes: SessaoRealizada[]; modelos: ModeloDocumento[]; sugestoes: SugestoesDocumento }) {
  const [tipo, setTipo] = useState('comparecimento');
  const [modo, setModo] = useState<'sessao' | 'periodo'>('sessao');
  const [atendimento, setAtendimento] = useState(sessoes[0] ? String(sessoes[0].id) : '');
  const [de, setDe] = useState(sessoes.at(-1)?.data ?? '');
  const [ate, setAte] = useState(sessoes[0]?.data ?? '');
  const [crefito, setCrefito] = useState(crefitoDoPerfil);
  const [destino, setDestino] = useState('');
  const [diasAfastamento, setDiasAfastamento] = useState('');
  const [inicioAfastamento, setInicioAfastamento] = useState(() => hojeLocal());
  const [obs, setObs] = useState('');
  const [itens, setItens] = useState<Item[]>([itemVazio('orientacao')]);
  const [campos, setCampos] = useState<string[]>([]);
  const [modeloId, setModeloId] = useState('');
  const [acompanhante, setAcompanhante] = useState('');
  const [sessaoAtestado, setSessaoAtestado] = useState('');
  const [cid, setCid] = useState('');
  const [cidAutorizado, setCidAutorizado] = useState(false);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [enviando, setEnviando] = useState(false);
  const [pronto, setPronto] = useState<string | null>(null);

  const comparecimento = tipo === 'comparecimento';
  const comItens = tipo === 'receituario' || tipo === 'solicitacao_exames';
  const principal = modelos.find((m) => m.tipo === tipo);
  const extras = principal?.extras ?? [];
  const escolhido = extras.find((e) => String(e.id) === modeloId);
  // O texto e os campos vêm do modelo escolhido: um com nome ou o principal da clínica.
  const modelo = escolhido ? { texto: escolhido.texto, campos: escolhido.campos } : principal;

  const trocar = (t: string) => {
    setTipo(t);
    setErros({});
    setPronto(null);
    setItens([itemVazio(t === 'receituario' ? 'orientacao' : '')]);
    setCampos([]);
    setModeloId('');
  };

  const emitir = async () => {
    setEnviando(true);
    setPronto(null);
    const corpo: Record<string, unknown> = { tipo, observacao: obs.trim() || null };
    if (modelo?.campos?.length) corpo.campos = modelo.campos.map((_, n) => (campos[n] ?? '').trim());
    if (escolhido) corpo.modelo_id = escolhido.id;
    if (comparecimento && acompanhante.trim()) corpo.acompanhante = acompanhante.trim();
    if (tipo === 'atestado' && sessaoAtestado) corpo.atendimento_id = Number(sessaoAtestado);
    if (tipo === 'atestado' && cid.trim()) Object.assign(corpo, { cid: cid.trim(), cid_autorizado: cidAutorizado });
    if (comparecimento) Object.assign(corpo, modo === 'sessao' ? { modo, atendimento_id: Number(atendimento) || null } : { modo, de, ate });
    else corpo.crefito = crefito.trim();
    if (comItens) {
      corpo.itens = itens.map((i) => ({
        ...(tipo === 'receituario' ? { categoria: i.categoria } : {}),
        descricao: i.descricao.trim(), uso: i.uso.trim() || null,
        ...(tipo === 'solicitacao_exames' && i.codigo ? { codigo: i.codigo } : {}),
        ...(tipo === 'receituario' && i.categoria === 'medicamento'
          ? { via: i.via || null, dose: i.dose.trim() || null, frequencia: i.frequencia.trim() || null, duracao: i.duracao.trim() || null, quantidade: i.quantidade.trim() || null }
          : {}),
      }));
    }
    if (tipo === 'encaminhamento') corpo.destino = destino.trim();
    if (tipo === 'atestado' && diasAfastamento.trim()) Object.assign(corpo, { afastamento_dias: Number(diasAfastamento), afastamento_inicio: inicioAfastamento });
    try {
      const r = await requisitar('POST', `/fisio/pacientes/${pacienteId}/documentos-clinica`, corpo);
      if (r.status === 201) {
        const pdf = String(r.json.pdf ?? '');
        setErros({});
        setObs(''); setDestino(''); setDiasAfastamento(''); setAcompanhante(''); setCid(''); setCidAutorizado(false); setSessaoAtestado('');
        setItens([itemVazio(tipo === 'receituario' ? 'orientacao' : '')]);
        setCampos([]);
        setPronto(pdf);
        window.open(pdf, '_blank', 'noopener');
        router.reload({ only: RECARREGAR });
      } else {
        const e = errosDe(r.json);
        setErros(Object.keys(e).length ? e : { geral: 'Não foi possível emitir. Tente de novo.' });
      }
    } catch {
      setErros({ geral: 'Sem conexão. Tente de novo.' });
    } finally {
      setEnviando(false);
    }
  };

  return (
    <fieldset className="flex flex-col gap-3 rounded-lg border border-border p-3" data-contract="fisio-doc-clinica-emitir">
      <legend className="px-1 text-sm font-semibold">Emitir documento</legend>
      <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="Tipo de documento">
        {Object.keys(opcoes.tipos).map((t) => (
          <Button key={t} type="button" size="sm" role="radio" aria-checked={tipo === t} variant={tipo === t ? 'default' : 'outline'} onClick={() => trocar(t)}>
            {CURTO[t] ?? opcoes.tipos[t]}
          </Button>
        ))}
      </div>

      {extras.length > 0 && (
        <div className="flex flex-col gap-1.5 sm:w-96" data-contract="fisio-doc-clinica-escolher-modelo">
          <Label htmlFor={`doc-cl-modelo-${pacienteId}`}>Modelo</Label>
          <Select value={modeloId || 'principal'} onValueChange={(v) => { setModeloId(v === 'principal' ? '' : v); setCampos([]); }}>
            <SelectTrigger id={`doc-cl-modelo-${pacienteId}`}><SelectValue /></SelectTrigger>
            <SelectContent>
              <SafeSelectItem value="principal">Principal da clínica</SafeSelectItem>
              {extras.map((e) => <SafeSelectItem key={e.id} value={String(e.id)}>{e.so_meu ? `${e.nome} (só meu)` : e.nome}</SafeSelectItem>)}
            </SelectContent>
          </Select>
          <Erro texto={erros.modelo_id} />
        </div>
      )}

      {modelo && (
        <div className="flex flex-col gap-1" data-contract="fisio-doc-clinica-texto">
          <span className="text-xs text-muted-foreground">Texto do modelo da clínica — o que está entre chaves é preenchido na emissão</span>
          <p className="rounded-lg bg-muted px-3 py-2 text-sm">{modelo.texto}</p>
        </div>
      )}

      {modelo?.campos?.length ? <CamposDoModelo campos={modelo.campos} valores={campos} setValores={setCampos} erros={erros} prefixo={`doc-cl-${pacienteId}`} /> : null}

      {comparecimento && (
        <div className="flex flex-col gap-3">
          <Segmented aria-label="Sessão ou período" value={modo} onValueChange={(v) => v && setModo(v as 'sessao' | 'periodo')}
            options={[{ value: 'sessao', label: 'Uma sessão' }, { value: 'periodo', label: 'Período' }]} />
          {modo === 'sessao' ? (
            sessoes.length ? (
              <div className="flex flex-col gap-1.5">
                <Label htmlFor={`doc-cl-sessao-${pacienteId}`}>Sessão</Label>
                <Select value={atendimento} onValueChange={setAtendimento}>
                  <SelectTrigger id={`doc-cl-sessao-${pacienteId}`} className="sm:w-80"><SelectValue placeholder="Escolha a sessão" /></SelectTrigger>
                  <SelectContent>
                    {sessoes.map((s) => <SafeSelectItem key={s.id} value={String(s.id)}>{`${s.dia} · ${s.entrada} às ${s.saida}`}</SafeSelectItem>)}
                  </SelectContent>
                </Select>
                <Erro texto={erros.atendimento_id} />
              </div>
            ) : (
              <p className="text-sm text-muted-foreground">Nenhuma sessão realizada nos últimos 120 dias. Use o período para datas mais antigas.</p>
            )
          ) : (
            <div className="grid gap-3 sm:grid-cols-2 sm:w-96">
              <div className="flex flex-col gap-1.5">
                <Label htmlFor={`doc-cl-de-${pacienteId}`}>De</Label>
                <Input id={`doc-cl-de-${pacienteId}`} type="date" value={de} onChange={(e) => setDe(e.target.value)} />
                <Erro texto={erros.de} />
              </div>
              <div className="flex flex-col gap-1.5">
                <Label htmlFor={`doc-cl-ate-${pacienteId}`}>Até</Label>
                <Input id={`doc-cl-ate-${pacienteId}`} type="date" value={ate} onChange={(e) => setAte(e.target.value)} />
                <Erro texto={erros.ate} />
              </div>
            </div>
          )}
        </div>
      )}

      {comparecimento && (
        <div className="flex flex-col gap-1.5 sm:w-96" data-contract="fisio-doc-clinica-acompanhante">
          <Label htmlFor={`doc-cl-acomp-${pacienteId}`}>Acompanhante (opcional)</Label>
          <Input id={`doc-cl-acomp-${pacienteId}`} maxLength={120} placeholder="Nome de quem acompanhou" value={acompanhante} onChange={(e) => setAcompanhante(e.target.value)} />
          <Erro texto={erros.acompanhante} />
        </div>
      )}

      {tipo === 'atestado' && (
        <div className="grid gap-3 sm:grid-cols-[20rem_10rem_minmax(0,1fr)]" data-contract="fisio-doc-clinica-atestado-extra">
          <div className="flex flex-col gap-1.5">
            <Label htmlFor={`doc-cl-sessao-at-${pacienteId}`}>Sessão atendida (opcional)</Label>
            <Select value={sessaoAtestado || 'nenhuma'} onValueChange={(v) => setSessaoAtestado(v === 'nenhuma' ? '' : v)}>
              <SelectTrigger id={`doc-cl-sessao-at-${pacienteId}`}><SelectValue /></SelectTrigger>
              <SelectContent>
                <SafeSelectItem value="nenhuma">Sem data e horário</SafeSelectItem>
                {sessoes.map((x) => <SafeSelectItem key={x.id} value={String(x.id)}>{`${x.dia} · ${x.entrada} às ${x.saida}`}</SafeSelectItem>)}
              </SelectContent>
            </Select>
            <Erro texto={erros.atendimento_id} />
          </div>
          <div className="flex flex-col gap-1.5">
            <Label htmlFor={`doc-cl-cid-${pacienteId}`}>CID-10 (opcional)</Label>
            <Input id={`doc-cl-cid-${pacienteId}`} maxLength={6} className="font-mono uppercase" placeholder="M54.5" value={cid} onChange={(e) => setCid(e.target.value)} />
            <Erro texto={erros.cid} />
          </div>
          {cid.trim() && (
            <div className="flex items-start gap-2 self-end text-sm">
              <Checkbox id={`doc-cl-cid-ok-${pacienteId}`} checked={cidAutorizado} onCheckedChange={(c) => setCidAutorizado(c === true)} />
              <Label htmlFor={`doc-cl-cid-ok-${pacienteId}`} className="font-normal">O paciente autorizou o CID no atestado (LGPD art. 11, I).</Label>
            </div>
          )}
          <Erro texto={erros.cid_autorizado} />
        </div>
      )}

      {tipo === 'atestado' && (
        <div className="flex flex-col gap-1.5" data-contract="fisio-doc-clinica-afastamento">
          <div className="grid gap-3 sm:w-96 sm:grid-cols-2">
            <div className="flex flex-col gap-1.5">
              <Label htmlFor={`doc-cl-dias-${pacienteId}`}>Afastamento (dias, opcional)</Label>
              <Input id={`doc-cl-dias-${pacienteId}`} type="number" inputMode="numeric" min={1} max={90} className="font-mono tabular-nums" value={diasAfastamento} onChange={(e) => setDiasAfastamento(e.target.value)} />
              <Erro texto={erros.afastamento_dias} />
            </div>
            <div className="flex flex-col gap-1.5">
              <Label htmlFor={`doc-cl-inicio-${pacienteId}`}>A partir de</Label>
              <Input id={`doc-cl-inicio-${pacienteId}`} type="date" value={inicioAfastamento} onChange={(e) => setInicioAfastamento(e.target.value)} />
              <Erro texto={erros.afastamento_inicio} />
            </div>
          </div>
          <p className="text-xs text-muted-foreground">Afastamento do ambiente de trabalho para a eficácia do tratamento (Res. COFFITO 464/2016, art. 1º, "b"). Em branco, o atestado sai sem afastamento.</p>
        </div>
      )}

      {tipo === 'encaminhamento' && (
        <div className="flex flex-col gap-1.5">
          <Label htmlFor={`doc-cl-destino-${pacienteId}`}>Para</Label>
          <Input id={`doc-cl-destino-${pacienteId}`} maxLength={160} list={`doc-cl-destinos-${pacienteId}`} placeholder="Profissional ou especialidade" value={destino} onChange={(e) => setDestino(e.target.value)} />
          <datalist id={`doc-cl-destinos-${pacienteId}`}>{sugestoes.destinos.map((d) => <option key={d} value={d} />)}</datalist>
          <Erro texto={erros.destino} />
        </div>
      )}

      {comItens && <Itens itens={itens} setItens={setItens} categorias={opcoes.categorias} vias={opcoes.vias ?? {}} exames={tipo === 'solicitacao_exames'} erros={erros}
        sugestoes={tipo === 'solicitacao_exames' ? sugestoes.exames : sugestoes.receituario.map((r) => r.descricao)} />}

      <div className="flex flex-col gap-1.5">
        <Label htmlFor={`doc-cl-obs-${pacienteId}`}>
          {tipo === 'encaminhamento' ? 'Motivo' : tipo === 'solicitacao_exames' ? 'Indicação (opcional)' : 'Observações (opcional)'}
        </Label>
        <Textarea id={`doc-cl-obs-${pacienteId}`} rows={3} maxLength={2000} value={obs} onChange={(e) => setObs(e.target.value)} />
        <Erro texto={erros.observacao} />
      </div>

      {!comparecimento && (
        <div className="flex flex-col gap-1.5 sm:w-72">
          <Label htmlFor={`doc-cl-crefito-${pacienteId}`}>Seu CREFITO</Label>
          <Input id={`doc-cl-crefito-${pacienteId}`} maxLength={40} placeholder="CREFITO-10/000000-F" value={crefito} onChange={(e) => setCrefito(e.target.value)} />
          <Erro texto={erros.crefito} />
        </div>
      )}

      <Erro texto={erros.geral ?? erros.tipo} />
      <div className="flex flex-wrap items-center gap-3">
        <Button type="button" disabled={enviando || (comparecimento && modo === 'sessao' && !atendimento)} onClick={() => void emitir()}>
          <FileText className="size-4" aria-hidden="true" /> {enviando ? 'Emitindo…' : 'Emitir e abrir o PDF'}
        </Button>
        {pronto && <a className="text-sm underline" href={pronto} target="_blank" rel="noopener noreferrer">Abrir de novo</a>}
      </div>
      <p className="text-xs text-muted-foreground">
        O documento fica registrado no prontuário e não muda, e sai com QR para conferência. Com o seu e-CPF (abaixo) ou o A1 da empresa no fiscal, o PDF sai assinado digitalmente (ICP-Brasil).
      </p>
    </fieldset>
  );
}

function Linha({ doc, podeEditar }: { doc: DocumentoClinica; podeEditar: boolean }) {
  const [msg, setMsg] = useState<string | null>(null);
  const [manual, setManual] = useState<{ link: string; codigo: string } | null>(null);
  const [enviando, setEnviando] = useState(false);

  const avisar = async () => {
    setEnviando(true); setMsg(null); setManual(null);
    try {
      const r = await requisitar('POST', `/fisio/documentos-clinica/${doc.id}/enviar`);
      const j = r.json as { modo?: string; erro?: string; wa_me?: { link: string; codigo: string } };
      if (r.status === 202) setMsg('Na fila: o paciente recebe o link e, depois, o código pelo WhatsApp da clínica.');
      else if (r.status === 200 && j.modo === 'manual' && j.wa_me) setManual(j.wa_me);
      else setMsg(MOTIVO_ENVIO[j.erro ?? ''] ?? 'Não foi possível enviar. Tente de novo.');
    } catch {
      setMsg('Sem conexão. Tente de novo.');
    } finally {
      setEnviando(false);
    }
  };

  return (
    <li className="flex flex-col gap-2 rounded-lg border border-border p-3" data-contract="fisio-doc-clinica">
      <div className="flex flex-wrap items-center gap-2 text-sm">
        <span className="font-medium">{doc.titulo}</span>
        {doc.origem === 'recepcao' && <Badge variant="outline">recepção</Badge>}
        <span className="font-mono text-xs tabular-nums text-muted-foreground">nº {doc.id} · {quando(doc.emitido_em)}</span>
        {doc.profissional && <span className="text-muted-foreground">· {doc.profissional}</span>}
        <span className="ml-auto flex gap-2">
          <Button size="sm" variant="outline" asChild>
            <a href={`/fisio/documentos-clinica/${doc.id}/pdf`} target="_blank" rel="noopener noreferrer"><Printer className="size-4" aria-hidden="true" /> Reimprimir</a>
          </Button>
          {podeEditar && (
            <Button size="sm" variant="outline" disabled={enviando} onClick={() => void avisar()}>
              <Send className="size-4" aria-hidden="true" /> Enviar pelo WhatsApp
            </Button>
          )}
        </span>
      </div>
      {manual && (
        <div className="flex flex-col gap-2 text-sm">
          <p>A clínica não tem número de WhatsApp ativo. Envie do seu aparelho, nesta ordem:</p>
          <div className="flex flex-wrap gap-2">
            <Button size="sm" variant="outline" asChild><a href={manual.link} target="_blank" rel="noopener noreferrer">1. Enviar o link</a></Button>
            <Button size="sm" variant="outline" asChild><a href={manual.codigo} target="_blank" rel="noopener noreferrer">2. Enviar o código</a></Button>
          </div>
          <p className="text-xs text-muted-foreground">O link anterior do portal deixou de valer. A mensagem não diz qual é o documento.</p>
        </div>
      )}
      {msg && <p className="text-xs text-muted-foreground" role="status">{msg}</p>}
    </li>
  );
}

function Nomeado({ tipo, atual, aoFechar }: { tipo: string; atual?: ModeloNomeado; aoFechar: () => void }) {
  const [nome, setNome] = useState(atual?.nome ?? '');
  const [texto, setTexto] = useState(atual?.texto ?? '');
  const [soMeu, setSoMeu] = useState(atual?.so_meu ?? false);
  const [erro, setErro] = useState<string | null>(null);
  const salvar = async () => {
    const e = await mandar(atual ? 'PUT' : 'POST', `/fisio/documentos-clinica/modelos/${tipo}/nomeados${atual ? `/${atual.id}` : ''}`, { nome, texto, so_meu: soMeu }, RECARREGAR);
    if (e) setErro(e.nome ?? e.texto ?? e.geral ?? 'Não foi possível salvar.');
    else aoFechar();
  };
  return (
    <div className="flex flex-col gap-2 rounded-lg border border-dashed border-border p-2" data-contract="fisio-doc-clinica-modelo-nomeado">
      <Input aria-label="Nome do modelo" maxLength={80} placeholder="Nome (ex.: Atestado de retorno ao trabalho)" value={nome} onChange={(e) => setNome(e.target.value)} />
      <Textarea aria-label="Texto do modelo com nome" rows={4} maxLength={2000} value={texto} onChange={(e) => setTexto(e.target.value)} />
      <div className="flex items-center gap-2 text-sm">
        <Checkbox id={`doc-cl-so-meu-${tipo}-${atual?.id ?? 'novo'}`} checked={soMeu} onCheckedChange={(c) => setSoMeu(c === true)} />
        <Label htmlFor={`doc-cl-so-meu-${tipo}-${atual?.id ?? 'novo'}`} className="font-normal">Só eu uso este modelo</Label>
      </div>
      {erro && <p className="text-xs text-destructive">{erro}</p>}
      <div className="flex flex-wrap gap-2">
        <Button size="sm" onClick={() => void salvar()}>Salvar modelo</Button>
        <Button size="sm" variant="ghost" onClick={aoFechar}>Cancelar</Button>
      </div>
    </div>
  );
}

function Modelos({ modelos, variaveis }: { modelos: ModeloDocumento[]; variaveis: Record<string, string> }) {
  const [aberto, setAberto] = useState<string | null>(null);
  const [texto, setTexto] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  // `${tipo}:novo` ou `${tipo}:${id}` — o modelo com nome aberto para editar.
  const [nomeado, setNomeado] = useState<string | null>(null);

  const abrir = (m: ModeloDocumento) => { setAberto(m.tipo); setTexto(m.texto); setErro(null); };
  const salvar = async (t: string, valor: string | null) => {
    const e = await mandar('PUT', `/fisio/documentos-clinica/modelos/${t}`, { texto: valor }, RECARREGAR);
    if (e) setErro(e.texto ?? e.geral ?? 'Não foi possível salvar.');
    else setAberto(null);
  };
  const remover = async (id: number) => {
    try { await requisitar('DELETE', `/fisio/documentos-clinica/modelos-nomeados/${id}`); } finally { router.reload({ only: RECARREGAR }); }
  };

  return (
    <details className="rounded-lg border border-border p-3" data-contract="fisio-doc-clinica-modelos">
      <summary className="cursor-pointer text-sm font-semibold">Modelos da clínica</summary>
      <p className="mt-2 text-xs text-muted-foreground">
        Variáveis: {Object.entries(variaveis).map(([k, v]) => `{${k}} ${v.toLowerCase()}`).join(' · ')}. Campos para preencher na hora: {'{{Rótulo}}'} texto · {'{{Rótulo|data}}'} data · {'{{Rótulo|opção A;opção B}}'} escolha. Mudar o modelo não muda documento já emitido.
      </p>
      <ul className="mt-3 flex flex-col gap-2">
        {modelos.map((m) => (
          <li key={m.tipo} className="flex flex-col gap-2 rounded-lg border border-border p-2">
            <div className="flex flex-wrap items-center gap-2 text-sm">
              <span className="font-medium">{m.rotulo}</span>
              {m.ajustado && <Badge variant="secondary">ajustado pela clínica</Badge>}
              {aberto !== m.tipo && (
                <Button size="sm" variant="ghost" className="ml-auto" onClick={() => abrir(m)}><Pencil className="size-4" aria-hidden="true" /> Editar</Button>
              )}
            </div>
            {aberto === m.tipo ? (
              <div className="flex flex-col gap-2">
                <Textarea aria-label={`Texto do modelo ${m.rotulo}`} rows={4} maxLength={2000} value={texto} onChange={(e) => setTexto(e.target.value)} />
                {erro && <p className="text-xs text-destructive">{erro}</p>}
                <div className="flex flex-wrap gap-2">
                  <Button size="sm" onClick={() => void salvar(m.tipo, texto)}>Salvar modelo</Button>
                  {m.ajustado && <Button size="sm" variant="outline" onClick={() => void salvar(m.tipo, null)}>Voltar ao padrão</Button>}
                  <Button size="sm" variant="ghost" onClick={() => setAberto(null)}>Cancelar</Button>
                </div>
              </div>
            ) : (
              <p className="text-sm text-muted-foreground">{m.texto}</p>
            )}
            {(m.extras ?? []).map((e) => (
              nomeado === `${m.tipo}:${e.id}` ? <Nomeado key={e.id} tipo={m.tipo} atual={e} aoFechar={() => setNomeado(null)} /> : (
                <div key={e.id} className="flex flex-wrap items-center gap-2 border-t border-border pt-2 text-sm">
                  <span>{e.nome}</span>
                  {e.so_meu && <Badge variant="outline">só meu</Badge>}
                  <span className="ml-auto flex gap-1">
                    <Button size="sm" variant="ghost" onClick={() => setNomeado(`${m.tipo}:${e.id}`)}><Pencil className="size-4" aria-hidden="true" /> Editar</Button>
                    <Button size="sm" variant="ghost" aria-label={`Apagar o modelo ${e.nome}`} onClick={() => void remover(e.id)}><Trash2 className="size-4" aria-hidden="true" /></Button>
                  </span>
                </div>
              )
            ))}
            {nomeado === `${m.tipo}:novo` ? <Nomeado tipo={m.tipo} aoFechar={() => setNomeado(null)} /> : (
              <Button size="sm" variant="outline" className="self-start" onClick={() => setNomeado(`${m.tipo}:novo`)}><Plus className="size-4" aria-hidden="true" /> Outro modelo de {m.rotulo.toLowerCase()}</Button>
            )}
          </li>
        ))}
      </ul>
    </details>
  );
}

function MeuCertificadoA1({ atual }: { atual: MeuCertificado | null }) {
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [senha, setSenha] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);

  const salvar = async () => {
    if (!arquivo) return;
    setOcupado(true); setErro(null);
    const f = new FormData();
    f.append('arquivo', arquivo);
    f.append('senha', senha);
    try {
      const r = await requisitar('POST', '/fisio/meu-certificado', f);
      if (r.status === 200) { setArquivo(null); setSenha(''); router.reload({ only: ['documento_clinica_opcoes'] }); }
      else { const e = errosDe(r.json); setErro(e.arquivo ?? e.senha ?? 'Não foi possível guardar o certificado.'); }
    } catch {
      setErro('Sem conexão. Tente de novo.');
    } finally {
      setOcupado(false);
    }
  };
  const remover = async () => {
    setOcupado(true);
    try { await requisitar('DELETE', '/fisio/meu-certificado'); router.reload({ only: ['documento_clinica_opcoes'] }); } finally { setOcupado(false); }
  };

  return (
    <details className="rounded-lg border border-border p-3" data-contract="fisio-doc-clinica-meu-certificado">
      <summary className="cursor-pointer text-sm font-semibold">Minha assinatura digital (e-CPF)</summary>
      {atual ? (
        <div className="mt-2 flex flex-wrap items-center gap-2 text-sm">
          <KeyRound className="size-4" aria-hidden="true" />
          <span>Os documentos que você emitir saem assinados por <b>{atual.titular}</b>{atual.valido_ate ? `, válido até ${atual.valido_ate}` : ''}.</span>
          <Button size="sm" variant="outline" className="ml-auto" disabled={ocupado} onClick={() => void remover()}>Remover</Button>
        </div>
      ) : (
        <div className="mt-2 flex flex-col gap-2">
          <p className="text-xs text-muted-foreground">Envie o arquivo .pfx do seu e-CPF A1 e a senha. Com ele, o que você emite sai assinado por você; sem ele, vale o A1 da empresa. O arquivo fica cifrado e só serve nesta empresa.</p>
          <div className="grid gap-2 sm:grid-cols-[minmax(0,1fr)_14rem_auto]">
            <Input type="file" accept=".pfx,.p12" aria-label="Arquivo do certificado" onChange={(e) => setArquivo(e.target.files?.[0] ?? null)} />
            <Input type="password" aria-label="Senha do certificado" placeholder="Senha" autoComplete="off" value={senha} onChange={(e) => setSenha(e.target.value)} />
            <Button type="button" size="sm" disabled={ocupado || !arquivo || !senha} onClick={() => void salvar()}>Guardar</Button>
          </div>
          {erro && <p className="text-xs text-destructive">{erro}</p>}
        </div>
      )}
    </details>
  );
}

const SEM_SUGESTOES: SugestoesDocumento = { destinos: [], receituario: [], exames: [] };

export default function DocumentosDaClinica({ pacienteId, crefitoDoPerfil = '', opcoes, documentos, sessoes, modelos, sugestoes, podeEditar }: {
  pacienteId: number; /** Já vem escrito; dá para trocar no documento. */ crefitoDoPerfil?: string; opcoes: OpcoesDocumentoClinica; documentos: DocumentoClinica[]; sessoes: SessaoRealizada[]; modelos: ModeloDocumento[]; sugestoes?: SugestoesDocumento; podeEditar: boolean;
}) {
  return (
    <div className="flex flex-col gap-4" data-contract="fisio-documentos-clinica">
      <p className="text-sm text-muted-foreground">
        Declaração de comparecimento, receituário (órteses, tecnologia assistiva, recursos, orientações e medicamentos), atestado, solicitação de exames e encaminhamento. Cada um fica no prontuário.
      </p>
      {podeEditar && <Emitir pacienteId={pacienteId} crefitoDoPerfil={crefitoDoPerfil} opcoes={opcoes} sessoes={sessoes} modelos={modelos} sugestoes={sugestoes ?? SEM_SUGESTOES} />}
      {documentos.length ? (
        <ul className="flex flex-col gap-2">
          {documentos.map((d) => <Linha key={d.id} doc={d} podeEditar={podeEditar} />)}
        </ul>
      ) : (
        <p className="text-sm text-muted-foreground" data-contract="fisio-doc-clinica-vazio">Nenhum documento emitido para este paciente.</p>
      )}
      {podeEditar && <Modelos modelos={modelos} variaveis={opcoes.variaveis} />}
      {podeEditar && <MeuCertificadoA1 atual={opcoes.meu_certificado ?? null} />}
    </div>
  );
}
