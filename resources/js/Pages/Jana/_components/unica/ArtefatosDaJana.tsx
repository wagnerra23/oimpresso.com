// Artefatos (UC-JUNICA-54, etapa 6): tudo o que a Jana terminou, o mais novo primeiro, com "Novo"
// até a pessoa abrir: o resultado de cada tarefa longa (a frase e as tabelas do cartão da tarefa) e o
// que ela montou pela conversa a pedido (UC-JUNICA-63); abre ao lado, com a planilha para baixar. Com a chave de Corrigir (UC-JUNICA-60) o
// servidor manda as versões, e só então aparecem Corrigir e Versões: a correção vira versão nova e a
// anterior continua consultável. Com a chave de Pedir uma mudança (UC-JUNICA-61) e a IA no ar, o
// servidor marca `pedir_mudanca`: o pedido vira tarefa da Jana e volta como versão nova.
// Na tela única o arquivo aberto vira aba, como um registro (UC-JUNICA-62); sem `onAbrir`, abre aqui mesmo.

import { router } from '@inertiajs/react';
import { ArrowLeft, FileText } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { ResultadoDoTrabalhoLongo, type RelatorioDoTrabalhoLongo } from './motor';
import { baixarPlanilha } from './planilha';

export type ArtefatoDaJana = {
  id: number;
  titulo: string;
  /** ISO 8601; `null` não chega (só entra o que terminou), mas o tipo admite. */
  terminado_em: string | null;
  novo: boolean;
  relatorio: RelatorioDoTrabalhoLongo;
  /** Só com Corrigir ligado. A 1 é a da Jana; a última é a atual (a mesma de `relatorio`). */
  versoes?: VersaoDoArtefato[];
  /** Só com Pedir uma mudança ligado e a IA no ar. */
  pedir_mudanca?: boolean;
  /** O pedido que a Jana ainda está fazendo neste arquivo. */
  mudando?: string | null;
  /** Quantas letras cabem na frase: o texto montado pela conversa (UC-JUNICA-63) é maior. */
  max_frase?: number;
};

export type VersaoDoArtefato = {
  numero: number;
  origem: 'jana' | 'correcao' | string;
  em: string | null;
  relatorio: RelatorioDoTrabalhoLongo;
};

function quando(iso: string | null): string {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return `Terminado em ${d.toLocaleDateString('pt-BR', { day: 'numeric', month: 'long' })}`;
}

function dataCurta(iso: string | null): string {
  const d = iso ? new Date(iso) : null;
  return d && !Number.isNaN(d.getTime()) ? d.toLocaleDateString('pt-BR', { day: 'numeric', month: 'long' }) : '';
}

function rotuloDaVersao(v: VersaoDoArtefato): string {
  const em = dataCurta(v.em);
  const de = v.origem === 'jana' ? 'da Jana' : v.origem === 'mudanca' ? 'mudada a pedido' : 'corrigida';
  return `Versão ${v.numero} · ${de}${em ? ` em ${em}` : ''}`;
}

/** Corrigir ali mesmo: a frase e as células da versão atual; colunas e linhas não mudam. */
function Corrigir({ a, onFim }: { a: ArtefatoDaJana; onFim: () => void }) {
  const [frase, setFrase] = useState(a.relatorio.frase);
  const [tabelas, setTabelas] = useState(a.relatorio.tabelas.map((t) => t.linhas.map((l) => l.map((c) => String(c ?? '')))));
  const [erro, setErro] = useState<string | null>(null);
  const [salvando, setSalvando] = useState(false);
  const mudar = (i: number, y: number, x: number, v: string) =>
    setTabelas((ts) => ts.map((t, ti) => (ti !== i ? t : t.map((l, yi) => (yi !== y ? l : l.map((c, xi) => (xi === x ? v : c)))))));
  const salvar = () => {
    setSalvando(true);
    setErro(null);
    router.post(
      `/forja/motor/artefatos/${a.id}/corrigir`,
      { frase, tabelas },
      {
        preserveScroll: true,
        preserveState: true,
        onSuccess: onFim,
        onError: (e) => setErro(Object.values(e)[0] ?? 'Não deu para salvar.'),
        onFinish: () => setSalvando(false),
      },
    );
  };
  return (
    <Stack gap={3} data-contract="jana-artefato-corrigir">
      <Textarea aria-label="Frase" value={frase} maxLength={a.max_frase ?? 400} onChange={(e) => setFrase(e.target.value)} />
      {a.relatorio.tabelas.map((t, i) => (
        <div key={i} className="overflow-x-auto">
          <table className="w-full text-sm">
            <caption className="text-left text-xs text-muted-foreground">{t.titulo}</caption>
            <thead>
              <tr>
                {t.colunas.map((c) => (
                  <th key={c} scope="col" className="px-1 text-left font-medium">
                    {c}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {(tabelas[i] ?? []).map((l, y) => (
                <tr key={y}>
                  {l.map((v, x) => (
                    <td key={x} className="p-1">
                      <Input aria-label={`${t.colunas[x] ?? 'Coluna'}, linha ${y + 1}`} value={v} maxLength={200} onChange={(e) => mudar(i, y, x, e.target.value)} />
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ))}
      {erro && (
        <p role="alert" className="text-sm text-destructive">
          {erro}
        </p>
      )}
      <Inline gap={2} wrap>
        <Button size="sm" onClick={salvar} disabled={salvando}>
          Salvar
        </Button>
        <Button size="sm" variant="ghost" onClick={onFim} disabled={salvando}>
          Cancelar
        </Button>
      </Inline>
      <p className="text-xs text-muted-foreground">Salvar guarda uma versão nova; a de agora continua em Versões.</p>
    </Stack>
  );
}

/** Pedir uma mudança: o pedido vira tarefa da Jana, que salva a versão nova e avisa na conversa. */
function PedirMudanca({ a }: { a: ArtefatoDaJana }) {
  const [pedido, setPedido] = useState('');
  const [aviso, setAviso] = useState<string | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  if (a.mudando) {
    return (
      <p role="status" className="text-sm text-muted-foreground">
        A Jana está mudando este arquivo: “{a.mudando}”. Ela avisa na conversa quando ficar pronto.
      </p>
    );
  }
  const pedir = (e: FormEvent) => {
    e.preventDefault();
    const texto = pedido.trim();
    if (!texto) return;
    setEnviando(true);
    setErro(null);
    router.post(
      `/forja/motor/artefatos/${a.id}/mudanca`,
      { pedido: texto },
      {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
          setPedido('');
          setAviso('Vou mudar o arquivo e aviso quando ficar pronto.');
        },
        onError: (er) => setErro(Object.values(er)[0] ?? 'Não deu para pedir.'),
        onFinish: () => setEnviando(false),
      },
    );
  };
  return (
    <Stack gap={1} asChild>
      <form onSubmit={pedir} data-contract="jana-artefato-mudanca">
        <Inline gap={2}>
          <Input aria-label="Pedir uma mudança" placeholder="Peça uma mudança neste arquivo" value={pedido} maxLength={500} onChange={(e) => setPedido(e.target.value)} />
          <Button type="submit" size="sm" disabled={enviando || !pedido.trim()}>
            Pedir uma mudança
          </Button>
        </Inline>
        {aviso && (
          <p role="status" className="text-sm text-muted-foreground">
            {aviso}
          </p>
        )}
        {erro && (
          <p role="alert" className="text-sm text-destructive">
            {erro}
          </p>
        )}
      </form>
    </Stack>
  );
}

export function Artefato({ a, onVoltar }: { a: ArtefatoDaJana; onVoltar: () => void }) {
  const [corrigindo, setCorrigindo] = useState(false);
  const [vendo, setVendo] = useState<number | null>(null);
  const versoes = a.versoes ?? [];
  const atual = versoes[versoes.length - 1]?.numero ?? 1;
  const antiga = vendo !== null && vendo !== atual ? versoes.find((v) => v.numero === vendo) ?? null : null;
  const relatorio = antiga?.relatorio ?? a.relatorio;
  return (
    <Stack gap={3} data-contract="jana-artefato">
      <Inline gap={2} wrap>
        <Button size="sm" variant="ghost" onClick={onVoltar}>
          <ArrowLeft className="h-4 w-4" aria-hidden /> Artefatos
        </Button>
      </Inline>
      <Stack gap={1}>
        <h3 className="text-base font-semibold">{a.titulo}</h3>
        <span className="text-xs text-muted-foreground">{quando(a.terminado_em)}</span>
      </Stack>
      {antiga && (
        <Inline gap={2} wrap>
          <span className="text-sm" role="status">
            Vendo a versão {antiga.numero}. A atual é a {atual}.
          </span>
          <Button size="sm" variant="link" onClick={() => setVendo(null)}>
            Voltar à atual
          </Button>
        </Inline>
      )}
      {corrigindo ? (
        <Corrigir a={a} onFim={() => setCorrigindo(false)} />
      ) : (
        <>
          <ResultadoDoTrabalhoLongo tarefa={{ id: a.id, trabalho_longo: { relatorio, cancelado: false, pode_cancelar: false } }} />
          <Inline gap={2} wrap>
            {a.versoes && !antiga && (
              <Button size="sm" variant="outline" onClick={() => setCorrigindo(true)}>
                Corrigir
              </Button>
            )}
            {relatorio.tabelas.length > 0 && (
              <Button size="sm" variant="outline" onClick={() => baixarPlanilha(a.titulo, relatorio.tabelas)}>
                Baixar planilha
              </Button>
            )}
          </Inline>
          {a.pedir_mudanca && !antiga && <PedirMudanca a={a} />}
        </>
      )}
      {versoes.length > 1 && !corrigindo && (
        <Stack gap={1} data-contract="jana-artefato-versoes">
          <h4 className="text-xs font-semibold uppercase text-muted-foreground">Versões</h4>
          <ul aria-label="Versões" className="divide-y rounded-md border text-sm">
            {[...versoes].reverse().map((v) => (
              <Inline asChild key={v.numero} gap={2} justify="between" className="px-3 py-1.5">
                <li>
                  <span>{rotuloDaVersao(v)}</span>
                  {v.numero === (antiga?.numero ?? atual) ? (
                    <Badge variant="neutral">{v.numero === atual ? 'Atual' : 'Aberta'}</Badge>
                  ) : (
                    <Button size="sm" variant="link" onClick={() => setVendo(v.numero === atual ? null : v.numero)}>
                      Ver
                    </Button>
                  )}
                </li>
              </Inline>
            ))}
          </ul>
        </Stack>
      )}
    </Stack>
  );
}

/** O arquivo que a resposta virou (UC-JUNICA-63), logo abaixo dela: abre em Artefatos, como uma aba. */
export function ArquivoDaConversa({ arquivo, onAbrir }: { arquivo: { id: number; titulo: string }; onAbrir: () => void }) {
  // Relê a lista para o arquivo novo contar em "Artefatos, 1 novo" e abrir na aba.
  useEffect(() => router.reload({ only: ['artefatos'] }), [arquivo.id]);
  return (
    <div className="px-4 pb-3" data-contract="unica-arquivo-da-resposta">
      <Inline asChild gap={3}>
        <button
          type="button"
          className="min-h-11 w-full max-w-md rounded-md border px-3 py-2 text-left text-sm hover:bg-muted"
          aria-label={`Abrir ${arquivo.titulo}`}
          onClick={() => {
            onAbrir();
            router.post(`/forja/motor/artefatos/${arquivo.id}/aberto`, {}, { preserveScroll: true, preserveState: true });
          }}
        >
          <FileText className="h-5 w-5 shrink-0 text-muted-foreground" aria-hidden />
          <span>
            <strong className="block font-medium">{arquivo.titulo}</strong>
            <span className="block text-xs text-muted-foreground">
              <Badge variant="info" className="mr-1.5">
                Novo
              </Badge>
              Guardado em Artefatos
            </span>
          </span>
        </button>
      </Inline>
    </div>
  );
}

export default function ArtefatosDaJana({ artefatos, onAbrir }: { artefatos: ArtefatoDaJana[]; onAbrir?: (a: ArtefatoDaJana) => void }) {
  const [abertoId, setAbertoId] = useState<number | null>(null);
  const aberto = artefatos.find((a) => a.id === abertoId) ?? null;

  const abrir = (a: ArtefatoDaJana) => {
    if (onAbrir) onAbrir(a);
    else setAbertoId(a.id);
    if (a.novo) router.post(`/forja/motor/artefatos/${a.id}/aberto`, {}, { preserveScroll: true, preserveState: true });
  };

  if (aberto) return <Artefato a={aberto} onVoltar={() => setAbertoId(null)} />;

  return (
    <Stack gap={3} data-contract="jana-artefatos">
      <p className="text-sm text-muted-foreground">Tudo que a Jana terminou. Abra para ver o resultado.</p>
      {artefatos.length === 0 ? (
        <p className="text-sm text-muted-foreground">Ainda não tem nada pronto. Quando ela terminar uma tarefa, o resultado aparece aqui.</p>
      ) : (
        <ul aria-label="Artefatos" className="divide-y rounded-md border">
          {artefatos.map((a) => (
            <li key={a.id}>
              <button type="button" className="w-full px-3 py-2 text-left text-sm hover:bg-muted" onClick={() => abrir(a)}>
                <strong className="block font-medium">{a.titulo}</strong>
                <span className="block text-xs text-muted-foreground">
                  {a.novo && (
                    <Badge variant="info" className="mr-1.5">
                      Novo
                    </Badge>
                  )}
                  {quando(a.terminado_em)}
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </Stack>
  );
}
