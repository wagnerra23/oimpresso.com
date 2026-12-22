// As três vistas da grade: lista agrupada, comparação de módulos e detalhe do pacote.
// Desenho: `ViewPacotes()` em prototipo-ui/cowork/Wagner/superadmin-page.jsx.

import { Fragment, useState, type ReactNode } from 'react';
import { Check, ChevronDown, ChevronRight, Infinity as Infinito } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Switch } from '@/Components/ui/switch';
import { plural } from '../../_components/assinatura';
import { AREAS, SEM_NOME, porArea, type ModuloDoPacote } from './modulos';
import { agruparIguais, ciclo, ehContrato, limites, limitesNaLinha, modulosDe, preco, type Grupo, type Pacote } from './pacote';

const COLUNAS = [
  { nome: 'Pacote', largura: 'w-[31%]' },
  { nome: 'Assinaturas', largura: 'w-[13%]' },
  { nome: 'Módulos liberados', largura: 'w-[27%]' },
  { nome: 'Limites', largura: 'w-[15%]' },
  { nome: 'Preço', largura: 'w-[14%]' },
];
const LINHA = 'group cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50';
const totalDe = (grupo: Grupo) => grupo.reduce((soma, p) => soma + p.assinantes, 0);

/** Na linha só o que foge do comum: todo contrato é privado e quase tudo é ativo. O detalhe mostra todas. */
function Tags({ p, todas = false }: { p: Pacote; todas?: boolean }) {
  return (
    <>
      {(todas || !p.ativo) && <Badge variant={p.ativo ? 'default' : 'secondary'}>{p.ativo ? 'ativo' : 'inativo'}</Badge>}
      {p.privado && (todas || !ehContrato(p)) && <Badge variant="outline">privado</Badge>}
      {p.avulso && <Badge variant="outline">avulso</Badge>}
    </>
  );
}

/** Uma marca por área, sempre na mesma posição: acesa quando o pacote libera algo dela. */
function MarcasDeArea({ modulos }: { modulos: ModuloDoPacote[] }) {
  return (
    <span className="flex items-center gap-1">
      {AREAS.map(({ nome, Icone }) => {
        const nomes = modulos.filter((m) => m.area === nome).map((m) => m.nome);
        const acesa = nomes.length > 0;
        return (
          <span
            key={nome}
            title={acesa ? `${nome}: ${nomes.join(', ')}` : `${nome}: nada liberado`}
            className={`inline-flex size-6 items-center justify-center rounded-md ${acesa ? 'bg-primary/15 text-primary' : 'text-muted-foreground/40'}`}
          >
            <Icone className="size-3.5" aria-hidden="true" />
            {acesa && <span className="sr-only">{nome}</span>}
          </span>
        );
      })}
    </span>
  );
}

function Celulas({ p, assinaturas, maior }: { p: Pacote; assinaturas: number; maior: number }) {
  const mods = modulosDe(p);
  const semNome = mods.filter((m) => m.area === SEM_NOME).length;
  return (
    <>
      <td className="px-4 py-3">
        <div className="flex flex-col gap-1.5">
          <span className="font-medium tabular-nums">{assinaturas}</span>
          <span aria-hidden="true" className="h-1 w-20 overflow-hidden rounded-full bg-muted">
            <span className="block h-full min-w-[3px] rounded-full bg-primary" style={{ width: `${(assinaturas / Math.max(1, maior)) * 100}%` }} />
          </span>
        </div>
      </td>
      <td className="px-4 py-3">
        {mods.length === 0 ? (
          <span className="text-warning-fg">Nenhum módulo</span>
        ) : (
          <div className="flex flex-col gap-1">
            <MarcasDeArea modulos={mods} />
            <span className="text-xs text-muted-foreground">
              {plural(mods.length, 'módulo', 'módulos')}
              {semNome > 0 && `, ${semNome} sem nome no sistema`}
            </span>
          </div>
        )}
      </td>
      <td className="px-4 py-3 text-xs text-muted-foreground">{limitesNaLinha(p)}</td>
      <td className="px-4 py-3">
        <div className="flex items-center justify-between gap-2">
          <div className="flex flex-col">
            <span className="font-medium tabular-nums">{preco(p)}</span>
            <span className="text-xs text-muted-foreground">por {ciclo(p)}</span>
          </div>
          <ChevronRight aria-hidden="true" className="size-4 text-muted-foreground opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100" />
        </div>
      </td>
    </>
  );
}

function Linha({ p, maior, onAbrir }: { p: Pacote; maior: number; onAbrir: (id: number) => void }) {
  return (
    <tr className={`${LINHA} ${p.ativo ? '' : 'opacity-60'}`} onClick={() => onAbrir(p.id)}>
      <td className="px-4 py-3">
        <div className="flex flex-wrap items-center gap-1.5">
          {/* O clique do botão sobe para a linha: um caminho só para mouse e teclado. */}
          <button type="button" className="text-left font-medium">
            {p.nome}
          </button>
          <Tags p={p} />
        </div>
        {p.descricao && <span className="line-clamp-1 text-xs text-muted-foreground">{p.descricao}</span>}
      </td>
      <Celulas p={p} assinaturas={p.assinantes} maior={maior} />
    </tr>
  );
}

function LinhaDeIguais({ grupo, maior, aberto, onAlternar, onAbrir }: { grupo: Grupo; maior: number; aberto: boolean; onAlternar: () => void; onAbrir: (id: number) => void }) {
  const Seta = aberto ? ChevronDown : ChevronRight;
  return (
    <>
      <tr className={LINHA} onClick={onAlternar}>
        <td className="px-4 py-3">
          <button type="button" aria-expanded={aberto} className="inline-flex items-center gap-1.5 text-left font-medium">
            <Seta className="size-4 text-muted-foreground" aria-hidden="true" />
            {grupo.length} contratos iguais
          </button>
          <div className="pl-[22px] text-xs text-muted-foreground">Mesmos módulos, limites e preço</div>
        </td>
        <Celulas p={grupo[0]} assinaturas={totalDe(grupo)} maior={maior} />
      </tr>
      {aberto && (
        <tr className="border-b last:border-0">
          <td colSpan={COLUNAS.length} className="bg-muted/40 px-4 py-3">
            <ul className="grid max-h-80 gap-x-4 overflow-y-auto sm:grid-cols-2 xl:grid-cols-3">
              {grupo.map((p) => (
                <li key={p.id}>
                  <button type="button" className="line-clamp-1 w-full rounded-md px-2 py-1.5 text-left hover:bg-muted" title={p.nome} onClick={() => onAbrir(p.id)}>
                    {p.nome}
                  </button>
                </li>
              ))}
            </ul>
          </td>
        </tr>
      )}
    </>
  );
}

function Secao({ titulo, nota, children }: { titulo: string; nota: string; children: ReactNode }) {
  return (
    <Card className="overflow-hidden py-0" role="region" aria-label={titulo}>
      <CardContent className="p-0">
        <div className="flex items-baseline gap-2 border-b px-4 py-3">
          <h2 className="text-sm font-semibold">{titulo}</h2>
          <span className="text-xs text-muted-foreground">{nota}</span>
        </div>
        {/* `relative` prende os textos sr-only (absolutos) à área de rolagem; sem ele a página alarga. */}
        <div className="relative overflow-x-auto">
          <table className="w-full min-w-[860px] table-fixed text-sm">
            <thead>
              <tr className="border-b text-left text-xs text-muted-foreground">
                {COLUNAS.map((c) => (
                  <th key={c.nome} scope="col" className={`px-4 py-2 font-medium ${c.largura}`}>
                    {c.nome}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>{children}</tbody>
          </table>
        </div>
      </CardContent>
    </Card>
  );
}

export function Lista({ pacotes, contratos, buscando, onAbrir }: { pacotes: Pacote[]; contratos: Pacote[]; buscando: boolean; onAbrir: (id: number) => void }) {
  // Sem registro = a pessoa não mexeu: fechado, ou aberto na busca, porque o achado pode estar lá dentro.
  const [abertos, setAbertos] = useState<Record<number, boolean>>({});
  const grupos = agruparIguais(contratos);
  const maior = Math.max(...pacotes.map((p) => p.assinantes), ...grupos.map(totalDe));

  return (
    <div className="flex flex-col gap-4">
      {pacotes.length > 0 && (
        <Secao titulo="Pacotes" nota="servem para qualquer cliente">
          {pacotes.map((p) => (
            <Linha key={p.id} p={p} maior={maior} onAbrir={onAbrir} />
          ))}
        </Secao>
      )}
      {contratos.length > 0 && (
        <Secao titulo="Contratos de cliente" nota={plural(contratos.length, 'pacote de um cliente só', 'pacotes de um cliente só')}>
          {grupos.map((g) => {
            const { id } = g[0];
            if (g.length === 1) return <Linha key={id} p={g[0]} maior={maior} onAbrir={onAbrir} />;
            const aberto = abertos[id] ?? buscando;
            return <LinhaDeIguais key={id} grupo={g} maior={maior} aberto={aberto} onAlternar={() => setAbertos((a) => ({ ...a, [id]: !aberto }))} onAbrir={onAbrir} />;
          })}
        </Secao>
      )}
    </div>
  );
}

/** Uma coluna por conteúdo diferente: contratos iguais dividem a mesma. */
export function Comparar({ pacotes, contratos }: { pacotes: Pacote[]; contratos: Pacote[] }) {
  const [soDiferencas, setSoDiferencas] = useState(false);
  const colunas = [...pacotes.map((p): Grupo => [p]), ...agruparIguais(contratos)].map((grupo) => ({
    id: grupo[0].id,
    nome: grupo.length === 1 ? grupo[0].nome : `${grupo.length} contratos iguais`,
    chaves: new Set(grupo[0].modulo_chaves),
  }));
  const todos = [...new Map([...pacotes, ...contratos].flatMap(modulosDe).map((m) => [m.chave, m])).values()];
  const visiveis = soDiferencas ? todos.filter((m) => colunas.some((c) => !c.chaves.has(m.chave))) : todos;

  return (
    <Card className="overflow-hidden py-0">
      <CardContent className="p-0">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
          <h2 className="text-sm font-semibold">Módulos por pacote</h2>
          <div className="flex items-center gap-2">
            <Switch id="pc-diferencas" checked={soDiferencas} onCheckedChange={setSoDiferencas} />
            <Label htmlFor="pc-diferencas" className="text-xs">
              Só diferenças
            </Label>
          </div>
        </div>
        {visiveis.length === 0 ? (
          <p className="px-4 py-8 text-sm text-muted-foreground">{soDiferencas ? 'Os pacotes mostrados liberam os mesmos módulos.' : 'Nenhum destes pacotes libera módulo.'}</p>
        ) : (
          <div className="relative max-h-[70vh] overflow-auto">
            <table className="w-full border-separate border-spacing-0 text-sm" aria-label="Módulos por pacote">
              <thead>
                <tr className="align-bottom text-xs">
                  <th scope="col" className="sticky left-0 top-0 z-20 min-w-[180px] border-b bg-card px-4 py-2.5 text-left font-medium text-muted-foreground">
                    Módulo
                  </th>
                  {colunas.map((c) => (
                    <th key={c.id} scope="col" className="sticky top-0 z-10 min-w-[98px] max-w-[160px] border-b bg-card px-1.5 py-2.5 text-center font-medium">
                      {c.nome}
                      <span className="block font-normal text-muted-foreground">{plural(c.chaves.size, 'módulo', 'módulos')}</span>
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {porArea(visiveis).map(({ area, Icone, modulos }) => (
                  <Fragment key={area}>
                    <tr>
                      <th scope="colgroup" colSpan={colunas.length + 1} className="border-b bg-muted/40 px-4 py-2 text-left text-xs font-semibold">
                        <span className="sticky left-4 inline-flex items-center gap-1.5">
                          <Icone className="size-3.5 text-muted-foreground" aria-hidden="true" />
                          {area}
                        </span>
                      </th>
                    </tr>
                    {modulos.map((m) => (
                      <tr key={m.chave} className="group">
                        <th scope="row" className="sticky left-0 z-10 border-b bg-card px-4 py-2 text-left font-normal">
                          {m.nome}
                        </th>
                        {colunas.map((c) => (
                          <td key={c.id} className="border-b px-3 py-2 text-center transition-colors group-hover:bg-muted/50">
                            {c.chaves.has(m.chave) ? (
                              <span className="inline-flex size-5 items-center justify-center rounded-full bg-primary/15 text-primary">
                                <Check className="size-3.5" aria-hidden="true" />
                                <span className="sr-only">liberado</span>
                              </span>
                            ) : (
                              <span className="sr-only">não liberado</span>
                            )}
                          </td>
                        ))}
                      </tr>
                    ))}
                  </Fragment>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </CardContent>
    </Card>
  );
}

function Dado({ rotulo, children }: { rotulo: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5">
      <dt className="text-xs text-muted-foreground">{rotulo}</dt>
      <dd className="font-medium tabular-nums">{children}</dd>
    </div>
  );
}

export function Detalhe({ p, onFechar, onEditar }: { p: Pacote | null; onFechar: () => void; onEditar: (id: number) => void }) {
  return (
    <Sheet open={p !== null} onOpenChange={(aberto) => !aberto && onFechar()}>
      {p && (
        <SheetContent className="w-[min(460px,92vw)] gap-0 text-sm sm:max-w-none" data-contract="superadmin.pacotes.detalhe">
          <SheetHeader className="gap-2 border-b px-5 py-4 pr-14">
            <div className="flex flex-wrap gap-1">
              <Tags p={p} todas />
            </div>
            <SheetTitle className="text-lg leading-snug">{p.nome}</SheetTitle>
            <SheetDescription>{p.descricao || 'Sem descrição'}</SheetDescription>
          </SheetHeader>

          <div className="flex flex-1 flex-col gap-6 overflow-y-auto px-5 py-5">
            <div className="flex items-baseline gap-1.5">
              <span className="text-2xl font-semibold tabular-nums">{preco(p)}</span>
              <span className="text-muted-foreground">por {ciclo(p)}</span>
            </div>

            <dl className="grid grid-cols-2 gap-4">
              <Dado rotulo="Assinaturas, com as vencidas">{p.assinantes}</Dado>
              <Dado rotulo="Teste">{p.trial_dias > 0 ? plural(p.trial_dias, 'dia', 'dias') : 'Sem teste'}</Dado>
            </dl>

            <section>
              <h3 className="mb-2 font-semibold">Limites</h3>
              <ul className="grid grid-cols-2 gap-2">
                {limites(p).map((l) => (
                  <li key={l.texto} className={`flex items-center gap-2 rounded-lg border px-3 py-2 ${l.temTeto ? 'font-medium' : 'text-muted-foreground'}`}>
                    {!l.temTeto && <Infinito className="size-4 shrink-0" aria-hidden="true" />}
                    {l.texto}
                  </li>
                ))}
              </ul>
            </section>

            <section className="flex flex-col gap-4">
              <h3 className="font-semibold">Módulos liberados</h3>
              {p.modulos.length === 0 ? (
                <p className="text-warning-fg">Nenhum módulo liberado neste pacote.</p>
              ) : (
                porArea(modulosDe(p)).map(({ area, Icone, modulos }) => (
                  <div key={area} className="flex gap-3">
                    <span className={`inline-flex size-8 shrink-0 items-center justify-center rounded-lg ${area === SEM_NOME ? 'bg-muted text-muted-foreground' : 'bg-primary/15 text-primary'}`}>
                      <Icone className="size-4" aria-hidden="true" />
                    </span>
                    <div>
                      <h4 className="font-medium">{area}</h4>
                      <p className="text-muted-foreground">{modulos.map((m) => m.nome).join(', ')}</p>
                    </div>
                  </div>
                ))
              )}
            </section>
          </div>

          <SheetFooter className="border-t px-5 py-4">
            <Button onClick={() => onEditar(p.id)}>Editar pacote</Button>
          </SheetFooter>
        </SheetContent>
      )}
    </Sheet>
  );
}
