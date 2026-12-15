// Um registro de um módulo (título, cliente, venda, OS, produto ou o caixa) ao lado da conversa, como a "tela ligada" do protótipo:
// caminho no menu, campos, o dado que pesou em destaque e o link para a tela de verdade. Só leitura; a
// permissão é conferida no servidor, pelo módulo dono.

import { Link } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import Chart from '@/Components/shared/Chart';
import SubNav from '@/Components/shared/SubNav';
import { Button } from '@/Components/ui/button';
import { brl, type RegistroLigado } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/tipos';
import { Carregando, MolduraDoLado } from './MolduraDoLado';

type Ficha = {
  caminho: string;
  titulo: string;
  campos: { chave: string; rotulo: string; valor: string }[];
  href: string;
  rotuloDoLink: string;
  serie?: { rotulo: string; valor: number }[];
};
type Leitura = { estado: 'lendo' } | { estado: 'sem' } | { estado: 'falhou' } | { estado: 'ok'; ficha: Ficha };

const POUCOS = 5;

/** Os registros da decisão, cada um abrindo ao lado. Muitos: mostra os primeiros e o resto a pedido. */
export function TelasLigadas({ ligadas, onAbrir }: { ligadas: RegistroLigado[]; onAbrir: (r: RegistroLigado) => void }) {
  const [todas, setTodas] = useState(false);
  if (ligadas.length === 0) return null;
  const visiveis = todas ? ligadas : ligadas.slice(0, POUCOS);
  return (
    <Inline wrap gap={2} role="group" aria-label="Telas ligadas" data-contract="telas-ligadas">
      {visiveis.map((r) => (
        <Button key={`${r.tipo}-${r.id}`} size="sm" variant="outline" className="min-h-11 md:min-h-8" onClick={() => onAbrir(r)}>
          <span className="max-w-64 overflow-hidden text-ellipsis whitespace-nowrap">{r.valor == null ? r.rotulo : `${r.rotulo} de ${brl(r.valor)}`}</span>
        </Button>
      ))}
      {visiveis.length < ligadas.length && (
        <Button size="sm" variant="ghost" className="min-h-11 md:min-h-8" onClick={() => setTodas(true)}>
          Mais {ligadas.length - visiveis.length}
        </Button>
      )}
    </Inline>
  );
}

/**
 * Os registros abertos ao lado, um por aba, na linha do título (protótipo jana-tela-unica, PR #12470).
 * Quem chama só mostra com duas ou mais. As abas são o `SubNav` do DS; o X fecha a aba à vista.
 */
export function AbasAoLado({
  abas,
  ativa,
  onEscolher,
  onFechar,
}: {
  abas: RegistroLigado[];
  ativa: string;
  onEscolher: (r: RegistroLigado) => void;
  onFechar: (r: RegistroLigado) => void;
}) {
  const chave = (r: RegistroLigado) => `${r.tipo}-${r.id}`;
  const aberta = abas.find((r) => chave(r) === ativa);
  return (
    <Inline gap={0} className="min-w-0 flex-1" data-contract="abas-ao-lado">
      <SubNav
        ariaLabel="Abertos ao lado"
        className="min-w-0 flex-1 border-b-0"
        items={abas.map((r) => ({ value: chave(r), label: r.rotulo }))}
        value={ativa}
        onChange={(v) => {
          const r = abas.find((a) => chave(a) === v);
          if (r) onEscolher(r);
        }}
      />
      {aberta && (
        <Button variant="ghost" size="sm" onClick={() => onFechar(aberta)} aria-label={`Fechar a aba ${aberta.rotulo}`}>
          <X className="h-3.5 w-3.5" aria-hidden />
        </Button>
      )}
    </Inline>
  );
}

export default function FichaAoLado({
  registro,
  abas,
  onVoltar,
  onFechar,
}: {
  registro: RegistroLigado;
  /** A barra de abas, quando há dois ou mais registros abertos. */
  abas?: ReactNode;
  /** Havia um painel aberto antes: volta para ele. */
  onVoltar?: () => void;
  onFechar: () => void;
}) {
  const [leitura, setLeitura] = useState<Leitura>({ estado: 'lendo' });
  const [vez, setVez] = useState(0);
  const { tipo, id, destaque } = registro;

  useEffect(() => {
    const parar = new AbortController();
    setLeitura({ estado: 'lendo' });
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
  }, [tipo, id, vez]);

  const ficha = leitura.estado === 'ok' ? leitura.ficha : null;
  return (
    <MolduraDoLado titulo={ficha?.titulo ?? registro.rotulo} abas={abas} onVoltar={onVoltar} onFechar={onFechar}>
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
        {ficha && (
          <>
            <p className="text-xs text-muted-foreground">{ficha.caminho}</p>
            <dl className="divide-y divide-border overflow-hidden rounded-lg border border-border">
              {ficha.campos.map((c) => (
                <div
                  key={c.chave}
                  data-destaque={c.chave === destaque || undefined}
                  className={`grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 px-3.5 py-2.5 ${c.chave === destaque ? 'border-l-2 border-l-primary bg-primary/10' : ''}`}
                >
                  <dt className="text-muted-foreground">{c.rotulo}</dt>
                  <dd className="break-words font-medium tabular-nums">{c.valor}</dd>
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
              <p className="text-xs text-muted-foreground">O destaque é o dado que a Jana usou nesta decisão.</p>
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
      </Stack>
    </MolduraDoLado>
  );
}
