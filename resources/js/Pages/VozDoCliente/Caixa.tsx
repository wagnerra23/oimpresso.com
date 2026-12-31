// @memcofre
//   tela: /voz-do-cliente
//   module: VozDoCliente
//   stories: thread modulos-faltantes/playbook/03 (executa também telas-soltas/playbook/05)
//   permissao: vozdocliente.triar ou superadmin (decisão PERM-VOZ) — checada no servidor
//
// Chamados: o que as pessoas relataram de dentro do sistema, com a tela em que aconteceu. Fila à
// esquerda, chamado aberto à direita — o texto do cliente é o conteúdo principal ([W] 2026-12-22).
// Só chamados (ADR 0507): Entrada = ninguém pegou · Em andamento = alguém está resolvendo · Concluídos =
// terminou, com a resposta. O trabalho interno é da Equipe, e a decisão do dono é do canal Chamados da Jana.
// Charter: ./Caixa.charter.md · Casos: ./Caixa.casos.md · RUNBOOK: memory/requisitos/VozDoCliente/RUNBOOK-caixa.md
// Âncora de design: prototipo-ui/cowork/Wagner/voz-do-cliente-page.jsx → VozDoClientePage()

import { useEffect, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import EmptyState from '@/Components/shared/EmptyState';
import SubNav from '@/Components/shared/SubNav';
import { Grid, Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Skeleton } from '@/Components/ui/skeleton';
import { cn } from '@/Lib/utils';
import AcoesDoChamado, { type Ajuda } from './_components/AcoesDoChamado';
import ChamadoAberto, { Selos } from './_components/ChamadoAberto';
import { idade, juntar, type Chamado, type Situacao } from './_components/chamado';

interface Filtro { situacao: Situacao; modulo: string; busca: string; mostrar: number; chamado: number | null }

interface Props {
  filtro: Filtro;
  /** Superadmin: a caixa junta os relatos de todas as empresas (decisão [W] 2026-12-11). */
  todas_empresas?: boolean;
  pode_decidir?: boolean;
  /** Tarefas parecidas e rascunho da IA, só com as funções ligadas (US-FORJA-030). */
  ajuda?: Ajuda;
  contagem: Record<Situacao, number>;
  /** Data do chamado mais antigo da Entrada — quanto tempo o cliente está esperando. */
  mais_antigo?: string | null;
  sinais?: { itens: Chamado[]; total: number; modulos: Array<{ nome: string; n: number }> };
  /** Chamados abertos, para dizer a qual este é igual. */
  abertos?: Array<{ id: number; texto: string }>;
}

const POR_VEZ = 20;
const ABAS: Array<{ id: Situacao; label: string; vazio: string; ajuda: string }> = [
  { id: 'pending', label: 'Entrada', vazio: 'Nenhum chamado esperando.', ajuda: 'O que chegar pelo botão “Reclamar ou sugerir” aparece aqui.' },
  { id: 'triaged', label: 'Em andamento', vazio: 'Nenhum chamado em andamento.', ajuda: 'Aceite um chamado da Entrada para começar.' },
  { id: 'closed', label: 'Concluídos', vazio: 'Nenhum chamado concluído.', ajuda: 'O chamado resolvido fica aqui, com a resposta.' },
];

function Fila({ itens, total, abrir, todasEmpresas, podeDecidir, abertos, ajuda, mais }: {
  ajuda?: Ajuda;
  itens: Chamado[];
  total: number;
  abrir: number | null;
  todasEmpresas: boolean;
  podeDecidir: boolean;
  abertos: Array<{ id: number; texto: string }>;
  mais: () => void;
}) {
  // Sem escolha, a tela larga já abre o primeiro da fila; a estreita mostra só a fila.
  const [escolhido, setEscolhido] = useState<number | null>(abrir);
  const marcado = itens.find((c) => c.id === escolhido);
  const aberto = marcado ?? itens[0];

  return (
    <Grid gap={0} className="overflow-hidden rounded-lg border bg-card lg:grid-cols-[minmax(320px,2fr)_3fr]">
      <div className={cn('min-w-0 lg:border-r', marcado && 'hidden lg:block')}>
        <ul aria-label="Fila de chamados" className="divide-y">
          {itens.map((c) => (
            <li key={c.id}>
              <button
                type="button"
                aria-current={c.id === aberto?.id ? 'true' : undefined}
                onClick={() => setEscolhido(c.id)}
                className={cn(
                  'block w-full px-4 py-3 text-left hover:bg-muted/50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring',
                  c.id === aberto?.id && 'lg:bg-muted',
                )}
              >
                <span className={cn('line-clamp-2 break-words text-sm', c.status === 'closed' ? 'text-muted-foreground' : 'font-medium')}>{c.texto}</span>
                <span className="mt-1 block text-xs text-muted-foreground">
                  {juntar([String(c.id), todasEmpresas ? c.empresa : c.autor, idade(c.quando)])}
                </span>
                <Inline gap={1} wrap className="mt-2 empty:hidden" asChild><span><Selos c={c} /></span></Inline>
              </button>
            </li>
          ))}
        </ul>
        {total > itens.length && (
          <div className="border-t p-3 text-center">
            <Button size="sm" variant="outline" onClick={mais}>Mostrar mais {Math.min(POR_VEZ, total - itens.length)}</Button>
          </div>
        )}
      </div>

      <div className={cn('min-w-0', !marcado && 'hidden lg:block')}>
        <Button variant="ghost" size="sm" className="ml-3 mt-3 lg:hidden" onClick={() => setEscolhido(null)}>
          <ArrowLeft aria-hidden="true" /> Voltar para a fila
        </Button>
        {aberto && (
          <ChamadoAberto c={aberto} todasEmpresas={todasEmpresas} acoes={<AcoesDoChamado key={aberto.id} c={aberto} decideDireto={podeDecidir} abertos={abertos} ajuda={ajuda} />} />
        )}
      </div>
    </Grid>
  );
}

export default function VozDoClienteCaixa({ filtro, todas_empresas = false, pode_decidir = false, contagem, mais_antigo = null, sinais, abertos = [], ajuda }: Props) {
  const [busca, setBusca] = useState(filtro.busca);
  const espera = useRef<ReturnType<typeof setTimeout>>(undefined);
  useEffect(() => () => clearTimeout(espera.current), []);
  const aba = ABAS.find((a) => a.id === filtro.situacao) ?? ABAS[0]!;
  const nenhum = contagem.pending + contagem.triaged + contagem.closed === 0;

  const ir = (parte: Partial<Filtro>) => {
    clearTimeout(espera.current);
    const f = { ...filtro, busca, mostrar: POR_VEZ, chamado: null, ...parte };
    router.get('/voz-do-cliente', {
      situacao: f.situacao,
      ...(f.modulo ? { modulo: f.modulo } : {}),
      ...(f.busca.trim() ? { busca: f.busca.trim() } : {}),
      ...(f.mostrar > POR_VEZ ? { mostrar: f.mostrar } : {}),
    }, { only: ['sinais', 'filtro'], preserveScroll: true, preserveState: true, replace: true });
  };
  const buscar = (texto: string) => {
    setBusca(texto);
    clearTimeout(espera.current);
    espera.current = setTimeout(() => ir({ busca: texto }), 350);
  };
  const limpar = () => { setBusca(''); ir({ busca: '', modulo: '' }); };

  const sub = nenhum ? 'Nenhum chamado ainda' : mais_antigo ? `O mais antigo chegou ${idade(mais_antigo)}` : 'Tudo que chegou já tem alguém cuidando';
  const modulos = sinais?.modulos ?? [];
  const daAba = contagem[aba.id];

  return (
    <AppShellV2 title="Chamados" breadcrumbItems={[{ label: todas_empresas ? 'Plataforma' : 'Sistema' }, { label: 'Chamados' }]}>
      <Head title="Chamados" />

      <div className="pb-8" data-screen-label="Chamados">
        <div data-contract="cabecalho">
          <PageHeader title="Chamados" subtitle={sub} />
        </div>

        <div className="space-y-4 px-6 pt-4">
          <div data-contract="abas">
            <SubNav
              ariaLabel="Situação dos chamados"
              value={aba.id}
              onChange={(id) => { setBusca(''); ir({ situacao: id as Situacao, modulo: '', busca: '' }); }}
              items={ABAS.map((a) => ({ value: a.id, label: a.label, badge: contagem[a.id] }))}
            />
          </div>

          {(modulos.length > 1 || filtro.modulo !== '') && (
            <nav data-contract="filtros" aria-label="Módulo">
              <Inline gap={2} wrap>
                {[{ nome: '', n: daAba }, ...modulos].map((m) => (
                  <Button key={m.nome} size="sm" variant={filtro.modulo === m.nome ? 'default' : 'outline'} aria-pressed={filtro.modulo === m.nome} onClick={() => ir({ modulo: m.nome })}>
                    {m.nome || 'Todos os módulos'}
                    <span className="ml-1 tabular-nums">{m.n}</span>
                  </Button>
                ))}
              </Inline>
            </nav>
          )}

          {(daAba > 8 || busca !== '') && (
            <Input
              type="search"
              aria-label="Buscar chamado"
              placeholder={`Buscar por número, texto, ${todas_empresas ? 'empresa ' : ''}ou pessoa`}
              className="max-w-md"
              maxLength={100}
              value={busca}
              onChange={(e) => buscar(e.target.value)}
            />
          )}

          <div data-contract="lista">
            {nenhum ? (
              <EmptyState
                title="Nenhum chamado ainda."
                description="Quando alguém usar o botão “Reclamar ou sugerir”, o chamado aparece aqui, com a tela em que aconteceu."
              />
            ) : (
              <DeferredComErro data="sinais" fallback={<Skeleton className="h-64 w-full" />} titulo="Não foi possível ler os chamados. Nenhum foi perdido.">
                {!sinais || sinais.itens.length === 0 ? (
                  filtro.busca || filtro.modulo
                    ? <EmptyState variant="search" icon="search-x" title={filtro.busca ? 'Nenhum chamado com essa busca.' : aba.vazio} action={<Button size="sm" variant="outline" onClick={limpar}>Limpar busca</Button>} />
                    : <EmptyState title={aba.vazio} description={aba.ajuda} />
                ) : (
                  <Fila
                    key={`${filtro.situacao}|${filtro.modulo}|${filtro.busca}|${filtro.chamado ?? ''}`}
                    itens={sinais.itens}
                    total={sinais.total}
                    abrir={filtro.chamado}
                    todasEmpresas={todas_empresas}
                    podeDecidir={pode_decidir}
                    ajuda={ajuda}
                    abertos={abertos}
                    mais={() => ir({ mostrar: filtro.mostrar + POR_VEZ })}
                  />
                )}
              </DeferredComErro>
            )}
          </div>

          <p className="text-xs text-muted-foreground">Ao concluir, quem relatou recebe a resposta aqui no sistema, em “Meus chamados”. Quem veio do WhatsApp recebe por lá, se a empresa ligou o aviso.</p>
        </div>
      </div>
    </AppShellV2>
  );
}
