// @docvault
//   tela: /ponto/relatorios
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-012
//   rules: R-PONT-001, R-PONT-005
//   tests: Modules/PontoWr2/Tests/Feature/RelatoriosIndexTest

import AppShellV2 from '@/Layouts/AppShellV2';
import PontoAreaHeader from '@/Pages/Ponto/_shared/PontoAreaHeader';
import { useMemo, useState, type MouseEvent, type ReactNode } from 'react';
import { baixarRelatorio } from '@/Pages/Ponto/_shared/baixarRelatorio';
import { Card, CardHeader, CardTitle, CardDescription, CardContent, CardFooter } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import {
  AlertCircle,
  ClipboardList,
  Clock,
  FileCheck,
  FileSpreadsheet,
  FileText,
  PiggyBank,
  Send,
  type LucideIcon,
} from 'lucide-react';

type IconKey =
  | 'FileText'
  | 'FileCheck'
  | 'FileSpreadsheet'
  | 'ClipboardList'
  | 'Clock'
  | 'PiggyBank'
  | 'AlertCircle'
  | 'Send';

type CorKey = 'blue' | 'emerald' | 'amber' | 'red' | 'violet';

interface Relatorio {
  chave: string;
  titulo: string;
  descricao: string;
  icone: IconKey;
  cor: CorKey;
  disponivel: boolean;
  /**
   * O relatório sai POR COLABORADOR (não em lote)? Quem decide é o backend — o
   * front não hardcoda a chave, senão a regra passa a viver em 2 lugares e drifa
   * no primeiro relatório novo. Ausente = false (compatível com payload antigo).
   */
  requer_colaborador?: boolean;
  /** Categoria opcional vinda do backend; default agrupa em "Geral". */
  categoria?: string;
}

interface Colaborador {
  id: number | string;
  nome: string;
}

interface Props {
  relatorios: Relatorio[];
  /** Opcional — quando o backend envia a lista, o filtro de colaborador aparece. */
  colaboradores?: Colaborador[];
}

const iconMap: Record<IconKey, LucideIcon> = {
  FileText,
  FileCheck,
  FileSpreadsheet,
  ClipboardList,
  Clock,
  PiggyBank,
  AlertCircle,
  Send,
};

// Avatar do card por "cor" lógica do backend → tokens do DS (sem cor crua).
// Azul (hue 240) é PROIBIDO no DS roxo: 'blue' cai no accent primary roxo.
const corClasses: Record<CorKey, string> = {
  blue: 'bg-primary/10 text-primary',
  emerald: 'bg-secondary text-secondary-foreground',
  amber: 'bg-muted text-muted-foreground',
  red: 'bg-destructive/10 text-destructive',
  violet: 'bg-accent text-accent-foreground',
};

const SEM_CATEGORIA = 'Geral';

function periodoAtual(): string {
  const agora = new Date();
  const mes = String(agora.getMonth() + 1).padStart(2, '0');
  return `${agora.getFullYear()}-${mes}`;
}

export default function RelatoriosIndex({ relatorios, colaboradores }: Props) {
  const listaColaboradores = colaboradores ?? [];
  const [periodo, setPeriodo] = useState<string>(periodoAtual);
  const [colaborador, setColaborador] = useState<string>('todos');

  // Agrupa cards por categoria preservando a ordem de chegada.
  const grupos = useMemo(() => {
    const mapa = new Map<string, Relatorio[]>();
    for (const r of relatorios) {
      const cat = r.categoria ?? SEM_CATEGORIA;
      const atual = mapa.get(cat) ?? [];
      atual.push(r);
      mapa.set(cat, atual);
    }
    // Disponíveis primeiro dentro de cada grupo (ordem estável): quem chega para gerar não passa
    // por cartões que não geram. A marcação de indisponível continua (UC-RELIDX-01).
    return Array.from(mapa.entries()).map(
      ([cat, itens]) => [cat, [...itens.filter((r) => r.disponivel), ...itens.filter((r) => !r.disponivel)]] as [string, Relatorio[]],
    );
  }, [relatorios]);

  // Monta a URL de geração (rota ponto.relatorios.gerar = /relatorios/{chave})
  // com período/colaborador como query params.
  const hrefGerar = (chave: string): string => {
    const params = new URLSearchParams();
    if (periodo) params.set('periodo', periodo);
    if (colaborador && colaborador !== 'todos') params.set('colaborador', colaborador);
    const qs = params.toString();
    return `/ponto/relatorios/${chave}${qs ? `?${qs}` : ''}`;
  };

  // Gerar (onda F backend, 2026-12-14): o pedido sai por fetch, e não mais pela navegação do link,
  // para a tela SABER o desfecho. Antes, um 422 ("AFD indisponível: …"), um 404 ou um 500 abriam a página
  // de erro crua do navegador, e um relatório lento deixava a tela muda. Agora:
  //  - erro do gerador → a mensagem que o servidor mandou aparece no próprio cartão (role="alert");
  //  - passou de LIMITE_MS → o pedido é cancelado e a tela diz que demorou demais;
  //  - deu certo → o arquivo é baixado com o nome que o servidor deu.
  // O endpoint é o mesmo GET de leitura (nada é gravado ao gerar); o `href` segue no link para quem abre
  // em nova aba.
  const [gerando, setGerando] = useState<string | null>(null);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [prontos, setProntos] = useState<Record<string, boolean>>({});
  const tituloGerando = relatorios.find((r) => r.chave === gerando)?.titulo;

  const gerar = async (r: Relatorio, ev: MouseEvent<HTMLAnchorElement>) => {
    // Ctrl/⌘/clique do meio: deixa o navegador abrir o link como sempre.
    if (ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.button !== 0) return;
    ev.preventDefault();
    if (gerando) return;
    setGerando(r.chave);
    setErros((e) => { const n = { ...e }; delete n[r.chave]; return n; });
    setProntos((p) => ({ ...p, [r.chave]: false }));
    const resultado = await baixarRelatorio(hrefGerar(r.chave), `${r.chave}-${periodo}`);
    setGerando(null);
    if (resultado.ok) setProntos((p) => ({ ...p, [r.chave]: true }));
    else setErros((e) => ({ ...e, [r.chave]: resultado.erro }));
  };

  return (
    <>
      <p role="status" aria-live="polite" className="sr-only">
        {tituloGerando ? `Gerando ${tituloGerando}. O arquivo é baixado quando ficar pronto.` : ''}
      </p>
      <div className="mx-auto max-w-7xl p-6 space-y-4">
        {/* ADR 0182 PageHeader canon — Wave Ponto 2026-05-22 */}
        <PontoAreaHeader active="relatorios" />

        {/* Filtros aplicados a todos os relatórios antes de gerar */}
        <Card>
          <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div className="space-y-1.5">
              <Label htmlFor="periodo">Período</Label>
              <Input
                id="periodo"
                type="month"
                value={periodo}
                onChange={(e) => setPeriodo(e.target.value)}
              />
            </div>

            {listaColaboradores.length > 0 && (
              <div className="space-y-1.5">
                <Label htmlFor="colaborador">Colaborador</Label>
                <Select value={colaborador} onValueChange={setColaborador}>
                  <SelectTrigger id="colaborador">
                    <SelectValue placeholder="Todos os colaboradores" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="todos">Todos os colaboradores</SelectItem>
                    {listaColaboradores.map((c) => (
                      <SelectItem key={c.id} value={String(c.id)}>
                        {c.nome}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            )}
          </CardContent>
        </Card>

        {grupos.map(([categoria, itens]) => (
          <section key={categoria} className="space-y-3">
            <div className="flex items-center gap-2">
              <h2 className="text-sm font-semibold text-foreground">{categoria}</h2>
              <Badge variant="secondary">{itens.length}</Badge>
            </div>

            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
              {itens.map((r) => {
                const Icon = iconMap[r.icone];

                // O espelho de ponto é peça de fiscalização e sai POR PESSOA — não
                // existe "espelho de todos". Enquanto o operador não escolher um
                // colaborador, o botão fica travado: entregar o documento de outra
                // pessoa numa auditoria é pior que não entregar.
                const semColaboradores = listaColaboradores.length === 0;
                const precisaEscolher = r.requer_colaborador === true && colaborador === 'todos';
                const podeGerar = r.disponivel && !precisaEscolher;
                const rotuloTravado = semColaboradores
                    ? 'Nenhum colaborador com ponto'
                    : 'Escolha um colaborador';

                return (
                  <Card key={r.chave} className={`flex flex-col${r.disponivel ? '' : ' bg-muted/40'}`}>
                    <CardHeader>
                      <div className="flex items-start justify-between gap-2">
                        <div className={`flex size-10 items-center justify-center rounded-lg ${corClasses[r.cor]}`}>
                          <Icon className="size-5" aria-hidden />
                        </div>
                        {r.disponivel ? (
                          <Badge variant="default">Disponível</Badge>
                        ) : (
                          <Badge variant="secondary">Indisponível</Badge>
                        )}
                      </div>
                      <CardTitle className="mt-3 text-base">{r.titulo}</CardTitle>
                      <CardDescription>{r.descricao}</CardDescription>
                    </CardHeader>

                    <CardContent className="flex-1" />

                    <CardFooter className="flex-col items-stretch gap-2">
                      {/* Relatório que o sistema não gera: frase, não botão travado (botão morto sai — onda F). */}
                      {!r.disponivel ? (
                        <p className="text-xs text-muted-foreground">
                          O sistema ainda não gera este relatório. Se a fiscalização pedir, fale com o suporte.
                        </p>
                      ) : (<>
                      <Button
                        size="sm"
                        variant={podeGerar ? 'default' : 'outline'}
                        disabled={!podeGerar}
                        asChild={podeGerar}
                        className="w-full"
                      >
                        {podeGerar ? (
                          <a
                            href={hrefGerar(r.chave)}
                            aria-label={`Gerar ${r.titulo}`}
                            aria-busy={gerando === r.chave || undefined}
                            aria-describedby={erros[r.chave] ? `relatorio-erro-${r.chave}` : undefined}
                            onClick={(ev) => gerar(r, ev)}
                          >
                            {gerando === r.chave ? 'Gerando…' : 'Gerar'}
                          </a>
                        ) : (
                          <span>{rotuloTravado}</span>
                        )}
                      </Button>
                      {erros[r.chave] && (
                        <p id={`relatorio-erro-${r.chave}`} role="alert" className="text-xs text-destructive">
                          {erros[r.chave]}
                        </p>
                      )}
                      {prontos[r.chave] && !erros[r.chave] && (
                        <p className="text-xs text-muted-foreground">Arquivo gerado — confira seus downloads.</p>
                      )}
                      {precisaEscolher && !semColaboradores && (
                        <p className="text-xs text-muted-foreground">
                          Sai por colaborador — escolha um no filtro acima.
                        </p>
                      )}
                      </>)}
                    </CardFooter>
                  </Card>
                );
              })}
            </div>
          </section>
        ))}
      </div>
    </>
  );
}

RelatoriosIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Relatórios · Ponto WR2" breadcrumbItems={[{ label: 'Ponto WR2' }, { label: 'Relatórios' }]}>
    {page}
  </AppShellV2>
);
