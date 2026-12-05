// @memcofre
//   tela: /paciente/{token}/saude/documentos
//   module: NucleoPaciente
//   stories: US-ASSOC-041 (Documentos pela foto e Meus remédios · UC-AMB-41..43) · US-ASSOC-042 (UC-AMB-44)
//   permissao: pública (sem login) — link + PIN + teleatendimento, business assinado no token
//
// Documentos da PRÓPRIA pessoa: foto em um toque + o tipo; foto nova soma-se ao documento e a anterior
// continua. Exame: o valor fica ao lado da foto, "digitado por você", sem faixa nem "alto/baixo".
// Meus remédios: só a lista (ADR 0487 item 1). A receita lida pela foto só aparece com a leitura ligada
// (desligada por padrão — item 3) e cada item só entra depois de a pessoa conferir.
import { router } from '@inertiajs/react';
import { Camera } from 'lucide-react';
import { useRef, useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { MolduraSaude } from './_components/MolduraSaude';
import type { DestinoDaBarra } from '../_components/Hoje';
import { dataCurta, enviar, recado } from './_components/saude';

interface Tipo { valor: string; rotulo: string }
interface Exame { nome: string | null; valor: string | null; unidade: string | null; digitado_por_voce: boolean }
interface Anterior { id: number; guardado_em: string; url: string }
interface Documento {
  id: number;
  tipo: string;
  rotulo: string;
  guardado_em: string;
  url: string;
  exame: Exame | null;
  anteriores: Anterior[];
}
interface Remedio { id: number; nome: string; como_toma: string | null; lido_da_foto: boolean; desde: string }
interface ItemLido { nome: string; como_toma: string; conferido: boolean }

interface Props {
  token: string;
  /** Barra de baixo do associado (fluxo único); null para o paciente só da clínica. */
  barra?: DestinoDaBarra[] | null;
  tipos: Tipo[];
  documentos: Documento[];
  remedios: Remedio[];
  ler_receita: boolean;
}

const base = (token: string) => `/paciente/${token}/saude`;

export default function Documentos({ token, tipos, documentos, remedios, ler_receita, barra }: Props) {
  const entrada = useRef<HTMLInputElement>(null);
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [anterior, setAnterior] = useState<number | null>(null);
  const [aviso, setAviso] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);

  const recarregar = () => router.reload({ only: ['documentos', 'remedios'] });

  function tirarFoto(anteriorId: number | null) {
    setAnterior(anteriorId);
    entrada.current?.click();
  }

  async function guardar(tipo: string) {
    if (!arquivo) return;
    setOcupado(true);
    const corpo = new FormData();
    corpo.append('arquivo', arquivo);
    corpo.append('tipo', tipo);
    if (anterior) corpo.append('anterior_id', String(anterior));
    const r = await enviar(`${base(token)}/documentos`, corpo);
    setOcupado(false);
    setArquivo(null);
    setAnterior(null);
    setAviso(r.status === 201 ? 'Documento guardado.' : recado(r.dados));
    if (r.status === 201) recarregar();
  }

  return (
    <MolduraSaude titulo="Documentos" token={token} barra={barra} ativo="documentos">
      <input
        ref={entrada}
        type="file"
        accept="image/*,application/pdf"
        capture="environment"
        className="sr-only"
        aria-label="Foto do documento"
        onChange={(e) => setArquivo(e.target.files?.[0] ?? null)}
      />
      {aviso && <p role="status" className="text-base">{aviso}</p>}

      {arquivo ? (
        <Stack gap={3} data-testid="escolher-tipo">
          <h2 className="text-lg font-semibold">{anterior ? 'Foto nova deste documento' : 'Que documento é este?'}</h2>
          {anterior ? (
            <Button type="button" className="min-h-11 text-base" disabled={ocupado} onClick={() => guardar(documentos.find((d) => d.id === anterior)?.tipo ?? 'outro')}>
              Guardar a foto nova
            </Button>
          ) : (
            <Inline gap={2} wrap>
              {tipos.map((t) => (
                <Button key={t.valor} type="button" variant="outline" className="min-h-11 text-base" disabled={ocupado} onClick={() => guardar(t.valor)}>
                  {t.rotulo}
                </Button>
              ))}
            </Inline>
          )}
          <Button type="button" variant="ghost" className="min-h-11 text-base" onClick={() => setArquivo(null)}>Cancelar</Button>
        </Stack>
      ) : (
        <Button type="button" className="min-h-11 text-base" onClick={() => tirarFoto(null)}>
          <Camera className="size-5" aria-hidden="true" /> Tirar foto
        </Button>
      )}

      <Stack gap={3} data-testid="lista-documentos">
        {documentos.length === 0 && <p className="text-base text-muted-foreground">Nenhum documento guardado ainda.</p>}
        {documentos.map((d) => (
          <CartaoDocumento key={d.id} token={token} doc={d} lerReceita={ler_receita} onFotoNova={() => tirarFoto(d.id)} onMudou={recarregar} />
        ))}
      </Stack>

      <MeusRemedios token={token} remedios={remedios} onMudou={recarregar} />
    </MolduraSaude>
  );
}

function CartaoDocumento({ token, doc, lerReceita, onFotoNova, onMudou }: {
  token: string; doc: Documento; lerReceita: boolean; onFotoNova: () => void; onMudou: () => void;
}) {
  const [digitando, setDigitando] = useState(false);
  const [conferencia, setConferencia] = useState<ItemLido[] | null>(null);

  return (
    <Stack gap={2} className="rounded-lg border p-4">
      <Inline justify="between" wrap>
        <span className="text-lg font-semibold">{doc.rotulo}</span>
        <span className="text-base text-muted-foreground">{dataCurta(doc.guardado_em)}</span>
      </Inline>
      <a href={doc.url} target="_blank" rel="noopener" className="min-h-11 text-base text-primary underline">Ver a foto</a>

      {doc.exame && (
        <p className="text-base" data-testid="exame-digitado">
          {doc.exame.nome}: <strong>{doc.exame.valor}{doc.exame.unidade ? ` ${doc.exame.unidade}` : ''}</strong> · digitado por você
        </p>
      )}
      {doc.tipo === 'exame' && !doc.exame && !digitando && (
        <Button type="button" variant="outline" className="min-h-11 text-base" onClick={() => setDigitando(true)}>Digitar resultado</Button>
      )}
      {digitando && <DigitarExame token={token} docId={doc.id} onFeito={() => { setDigitando(false); onMudou(); }} />}

      {lerReceita && doc.tipo === 'receita' && conferencia === null && (
        <Button
          type="button"
          variant="outline"
          className="min-h-11 text-base"
          onClick={async () => {
            const r = await enviar(`${base(token)}/remedios/receita/${doc.id}/leitura`, {});
            const itens = (r.dados.itens as { nome: string; como_toma: string | null }[] | undefined) ?? [];
            setConferencia(itens.map((i) => ({ nome: i.nome, como_toma: i.como_toma ?? '', conferido: false })));
          }}
        >
          Ler a receita
        </Button>
      )}
      {conferencia !== null && (
        <ConferirReceita token={token} docId={doc.id} itens={conferencia} setItens={setConferencia} onFeito={() => { setConferencia(null); onMudou(); }} />
      )}

      {doc.anteriores.length > 0 && (
        <Stack gap={1}>
          <span className="text-base text-muted-foreground">Fotos anteriores, guardadas:</span>
          {doc.anteriores.map((a) => (
            <a key={a.id} href={a.url} target="_blank" rel="noopener" className="min-h-11 text-base text-primary underline">Foto de {dataCurta(a.guardado_em)}</a>
          ))}
        </Stack>
      )}
      <Button type="button" variant="ghost" className="min-h-11 text-base" onClick={onFotoNova}>Foto nova deste documento</Button>
    </Stack>
  );
}

function DigitarExame({ token, docId, onFeito }: { token: string; docId: number; onFeito: () => void }) {
  const [nome, setNome] = useState('');
  const [valor, setValor] = useState('');
  const [unidade, setUnidade] = useState('');
  const [erro, setErro] = useState<string | null>(null);

  return (
    <Stack gap={2}>
      <Label htmlFor={`exame-nome-${docId}`} className="text-base">Nome do exame</Label>
      <Input id={`exame-nome-${docId}`} className="min-h-11 text-base" value={nome} onChange={(e) => setNome(e.target.value)} />
      <Label htmlFor={`exame-valor-${docId}`} className="text-base">Valor (como está no papel)</Label>
      <Input id={`exame-valor-${docId}`} className="min-h-11 text-base" value={valor} onChange={(e) => setValor(e.target.value)} />
      <Label htmlFor={`exame-unidade-${docId}`} className="text-base">Unidade (se tiver)</Label>
      <Input id={`exame-unidade-${docId}`} className="min-h-11 text-base" value={unidade} onChange={(e) => setUnidade(e.target.value)} />
      {erro && <p role="alert" className="text-base text-destructive">{erro}</p>}
      <Button
        type="button"
        className="min-h-11 text-base"
        onClick={async () => {
          const r = await enviar(`${base(token)}/documentos/${docId}/exame`, { nome, valor, unidade: unidade || null });
          if (r.status === 200) onFeito();
          else setErro(recado(r.dados));
        }}
      >
        Guardar o valor
      </Button>
    </Stack>
  );
}

function ConferirReceita({ token, docId, itens, setItens, onFeito }: {
  token: string; docId: number; itens: ItemLido[]; setItens: (i: ItemLido[]) => void; onFeito: () => void;
}) {
  const [erro, setErro] = useState<string | null>(null);
  const mudar = (k: number, campo: Partial<ItemLido>) => setItens(itens.map((it, i) => (i === k ? { ...it, ...campo } : it)));
  const conferidos = itens.filter((i) => i.conferido && i.nome.trim() !== '');

  return (
    <Stack gap={3} data-testid="conferir-receita">
      <p className="text-base">Confira cada remédio olhando a foto. Só entra na lista o que você marcar como conferido.</p>
      {itens.length === 0 && <p className="text-base text-muted-foreground">Nada foi lido. Escreva os remédios olhando a foto.</p>}
      {itens.map((it, k) => (
        <Stack key={k} gap={2} className="rounded-md border p-3">
          <Input aria-label="Nome do remédio" className="min-h-11 text-base" value={it.nome} onChange={(e) => mudar(k, { nome: e.target.value, conferido: false })} />
          <Input aria-label="Como toma" className="min-h-11 text-base" value={it.como_toma} onChange={(e) => mudar(k, { como_toma: e.target.value, conferido: false })} />
          <Label className="min-h-11 text-base">
            <Checkbox className="size-5" checked={it.conferido} onCheckedChange={(v) => mudar(k, { conferido: v === true })} /> Conferi, está igual à receita
          </Label>
        </Stack>
      ))}
      <Button type="button" variant="outline" className="min-h-11 text-base" onClick={() => setItens([...itens, { nome: '', como_toma: '', conferido: false }])}>Acrescentar um remédio da receita</Button>
      {erro && <p role="alert" className="text-base text-destructive">{erro}</p>}
      <Button
        type="button"
        className="min-h-11 text-base"
        disabled={conferidos.length === 0}
        onClick={async () => {
          const r = await enviar(`${base(token)}/remedios/receita/${docId}`, {
            itens: conferidos.map((i) => ({ nome: i.nome, como_toma: i.como_toma || null, conferido: true })),
          });
          if (r.status === 201) onFeito();
          else setErro(recado(r.dados));
        }}
      >
        Pôr os conferidos na minha lista
      </Button>
    </Stack>
  );
}

function MeusRemedios({ token, remedios, onMudou }: { token: string; remedios: Remedio[]; onMudou: () => void }) {
  const [nome, setNome] = useState('');
  const [comoToma, setComoToma] = useState('');
  const [erro, setErro] = useState<string | null>(null);

  return (
    <Stack gap={3} data-testid="meus-remedios">
      <h2 className="text-xl font-semibold">Meus remédios</h2>
      <p className="text-base text-muted-foreground">Só você vê esta lista. Ela serve para mostrar ao médico; o app não diz se a dose está certa.</p>
      {remedios.length === 0 && <p className="text-base text-muted-foreground">Nenhum remédio na lista.</p>}
      {remedios.map((r) => (
        <Stack key={r.id} gap={1} className="rounded-md border p-3">
          <span className="text-base font-semibold">{r.nome}</span>
          {r.como_toma && <span className="text-base">{r.como_toma}</span>}
          {r.lido_da_foto && <span className="text-base text-muted-foreground">Lido da foto, conferido por você</span>}
        </Stack>
      ))}
      <Label htmlFor="remedio-nome" className="text-base">Nome do remédio</Label>
      <Input id="remedio-nome" className="min-h-11 text-base" value={nome} onChange={(e) => setNome(e.target.value)} />
      <Label htmlFor="remedio-como" className="text-base">Como toma (por exemplo: 1 comprimido à noite)</Label>
      <Input id="remedio-como" className="min-h-11 text-base" value={comoToma} onChange={(e) => setComoToma(e.target.value)} />
      {erro && <p role="alert" className="text-base text-destructive">{erro}</p>}
      <Button
        type="button"
        className="min-h-11 text-base"
        onClick={async () => {
          const r = await enviar(`/paciente/${token}/saude/remedios`, { nome, como_toma: comoToma || null });
          if (r.status === 201) {
            setNome('');
            setComoToma('');
            setErro(null);
            onMudou();
          } else setErro(recado(r.dados));
        }}
      >
        Pôr na lista
      </Button>
    </Stack>
  );
}
