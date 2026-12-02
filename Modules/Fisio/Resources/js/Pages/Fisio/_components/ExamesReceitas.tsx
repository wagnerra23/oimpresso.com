// Exames e receitas que o paciente traz (US-FISIO-063). Protótipo: ExamesReceitas.dc.html.
// Casos: memory/requisitos/Fisio/_telas/exames-e-receitas.casos.md (UC-FER-*; conferência recolhida: UC-FER-24).
// Documento do prontuário não se apaga: "Tirar da lista" pede o motivo e o servidor grava quem
// tirou. O arquivo é servido por rota que confere a empresa; a tela nunca recebe caminho de disco.
import { useState } from 'react';
import { ChevronDown, ChevronRight, ExternalLink, FileText, ImageIcon, Paperclip, Sparkles } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import MedicamentosEmUso, { type Medicamento } from './MedicamentosEmUso';
import ConferirTranscricao, { TranscricaoConferida, type Transcricao } from './ConferirTranscricao';
import { mandar } from './salvarSecao';

export interface DocumentoFicha {
  id: number;
  tipo: string;
  data_documento: string | null;
  observacao: string | null;
  origem: 'clinica' | 'portal';
  status: 'prontuario' | 'pendente';
  formato: 'foto' | 'pdf' | null;
  url: string;
  anexado_por: string | null;
  anexado_em: string | null;
  transcrevivel: boolean;
  transcricao: Transcricao | null;
}

const ACEITOS = 'image/jpeg,image/png,image/webp,application/pdf';
const data = (iso: string | null) => (iso ? new Date(`${iso.slice(0, 10)}T12:00:00`).toLocaleDateString('pt-BR') : 'sem data');

function Anexar({ pacienteId, tipos }: { pacienteId: number; tipos: Record<string, string> }) {
  const [tipo, setTipo] = useState('receita');
  const [dataDoc, setDataDoc] = useState('');
  const [obs, setObs] = useState('');
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [enviando, setEnviando] = useState(false);
  const [chave, setChave] = useState(0);

  const enviar = async () => {
    if (!arquivo) {
      setErros({ arquivo: 'Escolha uma foto ou um PDF.' });
      return;
    }
    setEnviando(true);
    const corpo = new FormData();
    corpo.append('arquivo', arquivo);
    corpo.append('tipo', tipo);
    if (dataDoc) corpo.append('data_documento', dataDoc);
    if (obs.trim()) corpo.append('observacao', obs.trim());
    const e = await mandar('POST', `/fisio/pacientes/${pacienteId}/documentos`, corpo);
    setEnviando(false);
    if (e) return setErros(e);
    setArquivo(null); setDataDoc(''); setObs(''); setErros({}); setChave((k) => k + 1);
  };

  return (
    <fieldset className="flex flex-col gap-3 rounded-lg border border-border p-3" data-contract="fisio-documentos-anexar">
      <legend className="px-1 text-sm font-semibold">Anexar documento</legend>
      <div className="flex flex-col gap-1.5">
        <span id="doc-tipo" className="text-sm">Tipo</span>
        <Segmented aria-labelledby="doc-tipo" value={tipo} onValueChange={(v) => v && setTipo(v)}
          options={Object.entries(tipos).map(([value, label]) => ({ value, label }))} />
        {erros.tipo && <p className="text-xs text-destructive">{erros.tipo}</p>}
      </div>
      <div className="grid gap-3 sm:grid-cols-[10rem_minmax(0,1fr)]">
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="doc-data">Data do documento</Label>
          <Input id="doc-data" type="date" value={dataDoc} onChange={(e) => setDataDoc(e.target.value)} />
          {erros.data_documento && <p className="text-xs text-destructive">{erros.data_documento}</p>}
        </div>
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="doc-obs">Observação (opcional)</Label>
          <Input id="doc-obs" maxLength={500} value={obs} onChange={(e) => setObs(e.target.value)} />
        </div>
      </div>
      <div className="flex flex-col gap-1.5">
        <Label htmlFor="doc-arquivo">Foto ou PDF</Label>
        <Input key={chave} id="doc-arquivo" type="file" accept={ACEITOS} onChange={(e) => setArquivo(e.target.files?.[0] ?? null)} />
        <p className="text-xs text-muted-foreground">JPG, PNG, WebP ou PDF, até 10 MB. Fica no prontuário e só a sua clínica vê.</p>
        {(erros.arquivo || erros.geral) && <p className="text-xs text-destructive">{erros.arquivo ?? erros.geral}</p>}
      </div>
      <Button type="button" className="self-start" disabled={enviando} onClick={() => void enviar()}>
        <Paperclip className="size-4" aria-hidden="true" /> Anexar
      </Button>
    </fieldset>
  );
}

/** Miniatura do documento ao lado da conferência: compara o campo com o papel sem trocar de aba. */
function Miniatura({ doc }: { doc: DocumentoFicha }) {
  return (
    <a href={doc.url} target="_blank" rel="noopener noreferrer" data-contract="fisio-transcricao-miniatura"
      className="flex flex-col items-center gap-1 self-start rounded-md border border-border p-2 text-xs text-muted-foreground hover:bg-muted">
      {doc.formato === 'pdf' ? (
        <FileText className="size-16" aria-hidden="true" />
      ) : (
        <img src={doc.url} alt={`Documento: ${doc.data_documento ? data(doc.data_documento) : 'sem data'}`} loading="lazy"
          className="max-h-64 w-full rounded object-contain" />
      )}
      <span className="inline-flex items-center gap-1"><ExternalLink className="size-3" aria-hidden="true" /> Abrir em outra aba</span>
    </a>
  );
}

function Linha({ doc, tipos, podeEditar, transcricaoIa, conferindo = false, onConferir }: {
  doc: DocumentoFicha; tipos: Record<string, string>; podeEditar: boolean; transcricaoIa: boolean;
  /** Esta é a conferência aberta? Só uma por vez (UC-FER-24). */
  conferindo?: boolean;
  onConferir?: (abrir: boolean) => void;
}) {
  const [tirando, setTirando] = useState(false);
  const [motivo, setMotivo] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [lendo, setLendo] = useState(false);
  const Icone = doc.formato === 'pdf' ? FileText : ImageIcon;
  const receita = doc.tipo === 'receita';
  const t = doc.transcricao;

  const sugerir = () => {
    setLendo(true);
    void mandar('POST', `/fisio/documentos/${doc.id}/transcricao`).then((e) => {
      setLendo(false);
      if (e) setErro(e.transcricao ?? e.geral ?? 'Não foi possível ler o documento.');
    });
  };

  const pendente = doc.status === 'pendente';
  // Pendente do portal: "Recusar" usa o mesmo painel de motivo, na rota de recusa.
  const tirar = async () => {
    const e = await mandar('POST', `/fisio/documentos/${doc.id}/${pendente ? 'recusar' : 'tirar'}`, { motivo });
    if (e) setErro(e.motivo ?? e.geral ?? 'Não foi possível tirar da lista.');
  };
  const aceitar = async () => {
    const e = await mandar('POST', `/fisio/documentos/${doc.id}/aceitar`);
    if (e) setErro(e.documento ?? e.geral ?? 'Não foi possível aceitar.');
  };

  return (
    <li className="flex flex-col gap-2 rounded-lg border border-border p-3" data-contract="fisio-documento">
      <div className="flex flex-wrap items-center gap-2 text-sm">
        <Badge variant="secondary">{tipos[doc.tipo] ?? doc.tipo}</Badge>
        {pendente && <Badge variant="outline">enviado pelo portal{doc.anexado_em ? ` em ${data(doc.anexado_em)}` : ''}</Badge>}
        <span className="text-muted-foreground">{data(doc.data_documento)}</span>
        {doc.anexado_por && <span className="text-muted-foreground">· anexado por {doc.anexado_por}</span>}
        <span className="ml-auto flex gap-2">
          <Button size="sm" variant="outline" asChild>
            <a href={doc.url} target="_blank" rel="noopener noreferrer"><Icone className="size-4" aria-hidden="true" /> Abrir</a>
          </Button>
          {podeEditar && transcricaoIa && doc.transcrevivel && !t && (
            <Button size="sm" variant="outline" disabled={lendo} onClick={sugerir}>
              <Sparkles className="size-4" aria-hidden="true" /> {lendo ? 'Lendo a foto…' : 'Sugerir campos pela IA'}
            </Button>
          )}
          {podeEditar && pendente && !tirando && (
            <>
              <Button size="sm" variant="ghost" onClick={() => setTirando(true)}>Recusar</Button>
              <Button size="sm" onClick={() => void aceitar()}>Aceitar no prontuário</Button>
            </>
          )}
          {podeEditar && !pendente && !tirando && (
            <Button size="sm" variant="ghost" onClick={() => setTirando(true)}>Tirar da lista</Button>
          )}
        </span>
      </div>
      {doc.observacao && <p className="text-sm">{doc.observacao}</p>}
      {t?.status === 'pendente' && (podeEditar ? (
        <div className="flex flex-col gap-2" data-contract="fisio-transcricao-recolhida">
          <Button size="sm" variant="outline" className="self-start" aria-expanded={conferindo}
            aria-controls={`conferir-${doc.id}`} onClick={() => onConferir?.(!conferindo)}>
            {conferindo ? <ChevronDown className="size-4" aria-hidden="true" /> : <ChevronRight className="size-4" aria-hidden="true" />}
            {conferindo ? 'Fechar conferência' : `Conferir transcrição da ${receita ? 'receita' : 'IA'}`}
          </Button>
          {conferindo && (
            <div id={`conferir-${doc.id}`} className="grid gap-3 md:grid-cols-[12rem_minmax(0,1fr)]">
              <Miniatura doc={doc} />
              <ConferirTranscricao t={t} receita={receita} />
            </div>
          )}
        </div>
      ) : <p className="text-xs text-muted-foreground">Transcrição sugerida aguardando conferência.</p>)}
      {t?.status === 'conferida' && <TranscricaoConferida t={t} receita={receita} />}
      {!tirando && erro && <p className="text-xs text-destructive">{erro}</p>}
      {tirando && (
        <div className="flex flex-col gap-2">
          <Label htmlFor={`doc-motivo-${doc.id}`}>{pendente ? 'Por que recusar?' : 'Por que sai da lista?'}</Label>
          <Input id={`doc-motivo-${doc.id}`} maxLength={255} value={motivo} onChange={(e) => setMotivo(e.target.value)} />
          {erro && <p className="text-xs text-destructive">{erro}</p>}
          <p className="text-xs text-muted-foreground">{pendente ? 'O envio sai da lista e não entra no prontuário. Fica registrado quem recusou e por quê.' : 'O documento continua guardado no prontuário. Fica registrado quem tirou e quando.'}</p>
          <div className="flex gap-2">
            <Button size="sm" variant="destructive" onClick={() => void tirar()}>{pendente ? 'Recusar' : 'Tirar da lista'}</Button>
            <Button size="sm" variant="ghost" onClick={() => { setTirando(false); setErro(null); }}>Cancelar</Button>
          </div>
        </div>
      )}
    </li>
  );
}

function ChaveTranscricao({ ligada }: { ligada: boolean }) {
  const [confirmando, setConfirmando] = useState(false);
  const trocar = () => void mandar('POST', '/fisio/documentos/transcricao-ia', { ligado: !ligada }, ['transcricao_ia', 'documentos']).then(() => setConfirmando(false));
  return (
    <div className="flex flex-col gap-2 rounded-md bg-muted px-3 py-2 text-xs" data-contract="fisio-transcricao-chave">
      <div className="flex flex-wrap items-center gap-2">
        <span>Transcrição pela IA: <strong>{ligada ? 'ligada' : 'desligada'}</strong> nesta clínica.</span>
        <Button size="sm" variant="outline" className="ml-auto" onClick={() => (ligada ? trocar() : setConfirmando(true))}>{ligada ? 'Desligar' : 'Ligar'}</Button>
      </div>
      {confirmando && (
        <div className="flex flex-col gap-2">
          <p>A foto vai para o provedor de IA configurado, que não usa o conteúdo para treino. A IA só copia o que está escrito; cada campo é conferido por alguém da clínica antes de ir ao prontuário.</p>
          <div className="flex gap-2">
            <Button size="sm" onClick={trocar}>Ligar</Button>
            <Button size="sm" variant="ghost" onClick={() => setConfirmando(false)}>Cancelar</Button>
          </div>
        </div>
      )}
    </div>
  );
}

export default function ExamesReceitas({ pacienteId, tipos, documentos, medicamentos, podeEditar, transcricaoIa = false }: {
  pacienteId: number;
  tipos: Record<string, string>;
  documentos: DocumentoFicha[];
  medicamentos: Medicamento[];
  podeEditar: boolean;
  transcricaoIa?: boolean;
}) {
  // Como no protótipo: o que o paciente mandou pelo portal fica à parte, até alguém da clínica conferir.
  const pendentes = documentos.filter((d) => d.status === 'pendente');
  const noProntuario = documentos.filter((d) => d.status !== 'pendente');
  // Origem do medicamento transcrito: "Receita de dd/mm/aaaa" (data do documento).
  const receitas = Object.fromEntries(noProntuario.map((d) => [d.id, d.data_documento]));
  // Conferências pendentes ficam recolhidas e abrem uma por vez (UC-FER-24): várias abertas
  // empurravam a lista para baixo. O aviso no topo diz quantas faltam.
  const aConferir = podeEditar ? documentos.filter((d) => d.transcricao?.status === 'pendente') : [];
  const [conferindo, setConferindo] = useState<number | null>(null);
  const soReceitas = aConferir.every((d) => d.tipo === 'receita');
  const linha = (d: DocumentoFicha) => (
    <Linha key={d.id} doc={d} tipos={tipos} podeEditar={podeEditar} transcricaoIa={transcricaoIa}
      conferindo={conferindo === d.id} onConferir={(abrir) => setConferindo(abrir ? d.id : null)} />
  );

  return (
    <div className="flex flex-col gap-4" data-contract="fisio-exames-receitas">
      <p className="text-sm text-muted-foreground">Documentos que o paciente trouxe. Fazem parte do prontuário: tirar da lista não apaga o arquivo.</p>
      {aConferir.length > 0 && (
        <div role="status" className="flex flex-wrap items-center gap-2 rounded-md border border-border bg-muted px-3 py-2 text-sm" data-contract="fisio-transcricao-aviso">
          <Sparkles className="size-4" aria-hidden="true" />
          <strong>
            {aConferir.length} {soReceitas ? (aConferir.length === 1 ? 'receita' : 'receitas') : (aConferir.length === 1 ? 'documento' : 'documentos')} para conferir
          </strong>
          <span className="text-muted-foreground">A IA sugeriu os campos; nada vai ao prontuário antes de alguém conferir.</span>
          {conferindo === null && (
            <Button size="sm" variant="outline" className="ml-auto" onClick={() => setConferindo(aConferir[0]?.id ?? null)}>Conferir a primeira</Button>
          )}
        </div>
      )}
      {podeEditar && <ChaveTranscricao ligada={transcricaoIa} />}
      {podeEditar && <Anexar pacienteId={pacienteId} tipos={tipos} />}
      {pendentes.length > 0 && (
        <section className="flex flex-col gap-2" aria-labelledby={`doc-pendentes-${pacienteId}`} data-contract="fisio-documentos-pendentes">
          <h3 id={`doc-pendentes-${pacienteId}`} className="text-sm font-semibold">Enviados pelo paciente · aguardando conferência ({pendentes.length})</h3>
          <p className="text-xs text-muted-foreground">Só entram no prontuário quando alguém da clínica aceita.</p>
          <ul className="flex flex-col gap-2">
            {pendentes.map(linha)}
          </ul>
        </section>
      )}
      <section className="flex flex-col gap-2" aria-labelledby={`doc-lista-${pacienteId}`}>
        <h3 id={`doc-lista-${pacienteId}`} className="text-sm font-semibold">Documentos</h3>
        {noProntuario.length === 0 ? (
          <p className="text-sm text-muted-foreground">Nenhum exame ou receita no prontuário.</p>
        ) : (
          <ul className="flex flex-col gap-2">
            {noProntuario.map(linha)}
          </ul>
        )}
      </section>
      <MedicamentosEmUso pacienteId={pacienteId} medicamentos={medicamentos} podeEditar={podeEditar} receitas={receitas} />
    </div>
  );
}
