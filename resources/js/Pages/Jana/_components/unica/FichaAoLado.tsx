// Um registro de um módulo (título, cliente, venda, OS, produto ou o caixa) ao lado da conversa, como a "tela ligada" do protótipo:
// caminho no menu, campos, o dado que pesou em destaque e o link para a tela de verdade. Só leitura; a
// permissão é conferida no servidor, pelo módulo dono. Com `comTela`, "Resumo | Tela" troca a ficha pela tela de
// verdade do módulo, a mesma rota num quadro sem o menu (UC-JUNICA-32).

import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import Chart from '@/Components/shared/Chart';
import { Button } from '@/Components/ui/button';
import { brl } from './motor';
import type { RegistroLigado } from './motor';
import { Carregando, MolduraDoLado } from './MolduraDoLado';
import { comoTitulos, type RegistroAberto } from './abas';
import { enderecoDoLado } from './telaDoLado';
import { ehAvisoDaTela } from '@/Lib/tela-ao-lado';
import type { OfertaDeDesfazer } from './DesfazerNaConversa';

type Ficha = {
  caminho: string;
  titulo: string;
  campos: { chave: string; rotulo: string; valor: string }[];
  href: string;
  rotuloDoLink: string;
  serie?: { rotulo: string; valor: number }[];
};
type Vista = 'resumo' | 'tela';
type Leitura = { estado: 'lendo' } | { estado: 'sem' } | { estado: 'falhou' } | { estado: 'ok'; ficha: Ficha };

const POUCOS = 5;

/** Títulos com o mesmo nome (o motor manda só "Título") viram um botão que abre a lista deles (UC-JUNICA-97). */
function juntarTitulos(ligadas: RegistroLigado[]): RegistroAberto[] {
  const repetido = (r: RegistroLigado) => r.tipo === 'titulo' && ligadas.some((o) => o.tipo === 'titulo' && o.id !== r.id && o.rotulo === r.rotulo);
  const lista = comoTitulos(ligadas.filter(repetido));
  if (!lista) return ligadas;
  const primeiro = ligadas.findIndex(repetido);
  return ligadas.flatMap((r, i) => (i === primeiro ? [lista] : repetido(r) ? [] : [r]));
}

const nomeDoBotao = (r: RegistroAberto) => {
  if (r.itens) return `Ver os ${r.rotulo}`;
  return r.valor == null ? r.rotulo : `${r.rotulo} de ${brl(r.valor)}`;
};

/** Os registros da decisão, cada um abrindo ao lado. Muitos: mostra os primeiros e o resto a pedido. */
export function TelasLigadas({
  ligadas,
  onAbrir,
  noCartao,
}: {
  ligadas: RegistroLigado[];
  onAbrir: (r: RegistroAberto) => void;
  /** O título do cartão da conversa: os botões viram apoio, sem disputar com Sim, Editar e Depois, e o cliente que
   *  já está no título não repete o nome (UC-JUNICA-101). */
  noCartao?: string;
}) {
  const emApoio = noCartao !== undefined;
  const tom = emApoio ? 'max-w-full px-2 text-[length:var(--fs-3)] font-normal text-muted-foreground' : '';
  const nome = (r: RegistroAberto) => {
    const cheio = nomeDoBotao(r);
    return noCartao && r.tipo === 'cliente' && noCartao.includes(cheio.replace(/^Cliente: /, '')) ? 'Ver o cliente' : cheio;
  };
  const [todas, setTodas] = useState(false);
  if (ligadas.length === 0) return null;
  const botoes = juntarTitulos(ligadas);
  const visiveis = todas ? botoes : botoes.slice(0, POUCOS);
  return (
    <Inline wrap gap={2} role="group" aria-label="Telas ligadas" data-contract="telas-ligadas">
      {visiveis.map((r) => (
        <Button key={`${r.tipo}-${r.id}`} size="sm" variant={emApoio ? 'ghost' : 'outline'} className={`min-h-11 md:min-h-8 ${tom}`} onClick={() => onAbrir(r)}>
          <span className="max-w-64 overflow-hidden text-ellipsis whitespace-nowrap">{nome(r)}</span>
        </Button>
      ))}
      {visiveis.length < botoes.length && (
        <Button size="sm" variant="ghost" className="min-h-11 md:min-h-8" onClick={() => setTodas(true)}>
          Mais {botoes.length - visiveis.length}
        </Button>
      )}
    </Inline>
  );
}

export default function FichaAoLado({
  registro,
  onVoltar,
  onFechar,
  abas,
  semCabecalho = false,
  porCima = false,
  focoVez,
  comTela = false,
  conversaId,
  onDesfazivel,
  releitura = 0,
}: {
  /** Com `naTela`, abre direto na tela (o registro que a pessoa pediu); sem, no resumo. */
  registro: RegistroAberto;
  /** Havia um painel aberto antes: volta para ele. */
  onVoltar?: () => void;
  onFechar: () => void;
  abas?: ReactNode;
  /** Largo, as abas estão na barra de cima: o painel do registro não tem linha de título. */
  semCabecalho?: boolean;
  /** Celular: cobre a conversa (UC-JUNICA-40). */
  porCima?: boolean;
  focoVez?: number;
  /** Telas ao lado ligadas (toda empresa desde 2026-12-17): oferece a tela de verdade ao lado do resumo. */
  comTela?: boolean;
  /** Conversa que recebe a linha do que mudou quando a pessoa salva na tela (UC-JUNICA-33). */
  conversaId?: number;
  /** O Salvar da tela tem volta (UC-JUNICA-38): a conversa mostra o "Desfazer". `null` quando não tem. */
  onDesfazivel?: (oferta: OfertaDeDesfazer | null) => void;
  /** Muda quando a conversa desfez: relê o registro e recarrega a tela do quadro. */
  releitura?: number;
}) {
  const [leitura, setLeitura] = useState<Leitura>({ estado: 'lendo' });
  const [vista, setVista] = useState<Vista>('resumo');
  const [vez, setVez] = useState(0);
  const [aviso, setAviso] = useState<string | null>(null);
  const quadro = useRef<HTMLIFrameElement | null>(null);
  const { tipo, id, destaque } = registro;
  const pedidaNaTela = registro.naTela === true;

  useEffect(() => {
    const parar = new AbortController();
    setLeitura({ estado: 'lendo' });
    // Trocar de registro volta ao resumo (UC-JUNICA-32); o que a pessoa pediu na conversa abre na tela (UC-JUNICA-31).
    setVista(pedidaNaTela ? 'tela' : 'resumo');
    fetch(`/ia/unica/ficha/${tipo}/${id}`, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      signal: parar.signal,
    })
      .then(async (r): Promise<Leitura> => (r.ok ? { estado: 'ok', ficha: await r.json() } : { estado: r.status === 404 ? 'sem' : 'falhou' }))
      .catch((): Leitura => ({ estado: 'falhou' }))
      .then((nova) => {
        if (!parar.signal.aborted) setLeitura(nova);
      });
    return () => parar.abort();
  }, [tipo, id, vez, pedidaNaTela, releitura]);

  const ficha = leitura.estado === 'ok' ? leitura.ficha : null;
  const tela = comTela && ficha ? enderecoDoLado(ficha.href) : null;
  const naTela = tela !== null && vista === 'tela';

  // A tela do quadro salvou (UC-JUNICA-33): o servidor relê o registro com a permissão da pessoa, compara com o
  // que este painel mostrava e guarda na conversa a linha do que mudou. O resumo passa a ser o de agora.
  const fichaAgora = useRef<Ficha | null>(null);
  fichaAgora.current = ficha;
  const desfazivel = useRef(onDesfazivel);
  desfazivel.current = onDesfazivel;
  useEffect(() => {
    setAviso(null);
  }, [tipo, id]);
  useEffect(() => {
    if (!naTela || !conversaId) return undefined;
    let ocupado = false;
    const ouvir = (e: MessageEvent) => {
      const antes = fichaAgora.current;
      if (ocupado || !antes || !ehAvisoDaTela(e, quadro.current?.contentWindow)) return;
      ocupado = true;
      const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
      fetch(`/ia/unica/conversas/${conversaId}/mudou-ao-lado`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ tipo, registro: id, antes: antes.campos.map((c) => ({ chave: c.chave, valor: c.valor })) }),
      })
        .then(async (r) => {
          if (!r.ok) return;
          const corpo = (await r.json()) as {
            linha: string | null;
            ficha: Ficha;
            desfazer?: { rascunho: number; ate: string; rotulo: string } | null;
          };
          setLeitura({ estado: 'ok', ficha: corpo.ficha });
          if (corpo.linha) setAviso(corpo.linha);
          desfazivel.current?.(corpo.desfazer ? { ...corpo.desfazer, tipo, registro: id, titulo: corpo.ficha.titulo } : null);
        })
        .catch(() => undefined)
        .finally(() => {
          ocupado = false;
        });
    };
    window.addEventListener('message', ouvir);
    return () => window.removeEventListener('message', ouvir);
  }, [naTela, conversaId, tipo, id]);
  return (
    <MolduraDoLado titulo={ficha?.titulo ?? registro.rotulo} onVoltar={onVoltar} onFechar={onFechar} abas={abas} semCabecalho={semCabecalho} porCima={porCima} focoVez={focoVez}>
      <Stack gap={3} className="text-sm" data-contract="ficha-ao-lado">
        {leitura.estado === 'lendo' && <Carregando />}
        {leitura.estado === 'sem' && <p role="status">Não encontrei este registro, ou você não pode vê-lo.</p>}
        {leitura.estado === 'falhou' && (
          <>
            <p role="alert">Não consegui abrir agora.</p>
            <Inline>
              <Button size="sm" variant="outline" onClick={() => setVez((v) => v + 1)}>
                Tentar de novo
              </Button>
            </Inline>
          </>
        )}
        {tela && (
          <Inline gap={1} role="group" aria-label="Como ver o registro" data-contract="ficha-vista">
            {(['resumo', 'tela'] as const).map((v) => (
              <Button key={v} size="sm" variant={vista === v ? 'secondary' : 'ghost'} aria-pressed={vista === v} className="min-h-11 md:min-h-8" onClick={() => setVista(v)}>
                {v === 'resumo' ? 'Resumo' : 'Tela'}
              </Button>
            ))}
          </Inline>
        )}
        {naTela && ficha && (
          <iframe
            ref={quadro}
            key={`${tela}#${releitura}`}
            src={tela}
            title={`Tela de ${ficha.titulo}`}
            className="h-[70vh] min-h-96 w-full rounded-lg border border-border bg-background"
            data-contract="ficha-tela"
          />
        )}
        {ficha && !naTela && (
          <>
            <p className="text-xs text-muted-foreground">
              <span className="sr-only">No menu: </span>
              {ficha.caminho}
            </p>
            <dl aria-label={`Dados de ${ficha.titulo}`} className="divide-y divide-border overflow-hidden rounded-lg border border-border">
              {ficha.campos.map((c) => (
                <div
                  key={c.chave}
                  data-destaque={c.chave === destaque || undefined}
                  className={`grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 px-3.5 py-2.5 ${c.chave === destaque ? 'border-l-2 border-l-primary bg-primary/10' : ''}`}
                >
                  <dt className="text-muted-foreground">{c.rotulo}</dt>
                  <dd className="break-words font-medium tabular-nums">
                    {c.valor}
                    {c.chave === destaque && <span className="sr-only"> (é o dado que a Jana usou nesta decisão)</span>}
                  </dd>
                </div>
              ))}
            </dl>
            {ficha.serie && ficha.serie.length > 1 && (
              <Chart
                data={ficha.serie.map((p) => ({ label: p.rotulo, value: p.valor }))}
                height={120}
                color="var(--color-primary)"
                referenceLines={ficha.serie.some((p) => p.valor < 0) ? [{ value: 0, label: 'Zero' }] : undefined}
                formatValue={brl}
                keyboard
                ariaLabel="Saldo previsto, dia a dia"
              />
            )}
            {ficha.campos.some((c) => c.chave === destaque) && (
              <p aria-hidden className="text-xs text-muted-foreground">O destaque é o dado que a Jana usou nesta decisão.</p>
            )}
            {ficha.href.startsWith('/') && !ficha.href.startsWith('//') && (
              <Inline>
                <Button size="sm" variant="outline" asChild>
                  <Link href={ficha.href}>{ficha.rotuloDoLink}</Link>
                </Button>
              </Inline>
            )}
          </>
        )}
        {aviso && (
          <p role="status" className="text-xs text-muted-foreground" data-contract="ficha-mudou">
            A conversa já sabe: {aviso}
          </p>
        )}
        {naTela && ficha && (
          <Inline>
            <Button size="sm" variant="outline" asChild>
              <Link href={ficha.href}>Abrir a tela inteira</Link>
            </Button>
          </Inline>
        )}
      </Stack>
    </MolduraDoLado>
  );
}
