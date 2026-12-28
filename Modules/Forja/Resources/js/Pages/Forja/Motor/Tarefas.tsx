// /forja/motor/tarefas: as tarefas do gerente numa página própria (US-FORJA-014, onda B).
//
// Lista em seções, na ordem: "Precisa de você" (no topo, com contador), "Trabalhando", "Parado" e
// "Feito" (recolhida, só as dos últimos dias). Cada linha traz o título, o próximo passo (ou a
// pergunta que espera o dono), o selo do estado e quando mudou. Dentro de uma seção com mais de um
// tipo de tarefa, as linhas se agrupam pelo tipo (cobrança, reposição, avisos). O filtro
// "Só o que precisa de mim" deixa só a primeira seção.
//
// Tocar numa linha abre o detalhe (painel do lado no computador, tela cheia no celular):
// resumo, passos com marca, o que espera o dono e o histórico. Nada se aprova aqui: o que sai da
// empresa continua sendo cartão em /forja/motor. Tudo vem montado do servidor
// (PaginaDasTarefas): esta tela não faz conta.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, usePage } from '@inertiajs/react';
import { useMemo, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';
import { fmtRelative } from '@/Lib/datetime-br';
import DetalheDaTarefa from './_components/DetalheDaTarefa';
import { ESTADOS_DO_TRABALHO, type SecaoDeTarefas, type TarefaNaPagina } from './_components/tipos';

type Props = {
  secoes: SecaoDeTarefas[];
  precisam_de_voce: number;
  total: number;
  feito_dias: number;
  // ?tarefa=ID: abre já no detalhe daquela tarefa.
  abrir: number | null;
};

const VAZIO_PARADO = (): string => 'Nenhuma tarefa parada.';

const VAZIO: Record<string, (dias: number) => string> = {
  precisa_de_voce: () => 'Nenhuma tarefa precisa de você agora.',
  trabalhando: () => 'O gerente não está tocando nenhuma tarefa agora.',
  parado: VAZIO_PARADO,
  feito: (dias) => `Nenhuma tarefa terminou nos últimos ${dias} dias.`,
};

function Linha({ t, onAbrir }: { t: TarefaNaPagina; onAbrir: (id: number) => void }) {
  const estado = ESTADOS_DO_TRABALHO.find((e) => e.chave === t.estado);
  return (
    <li data-testid={`tarefa-${t.id}`}>
      <button
        type="button"
        onClick={() => onAbrir(t.id)}
        className="w-full rounded-md px-2 py-3 text-left hover:bg-muted/60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
      >
        <Stack gap={1}>
          <Inline gap={2} justify="between" align="start">
            <span className="font-medium">{t.titulo}</span>
            <Badge variant={estado?.variante ?? 'neutral'} className="shrink-0">
              {t.rotulo_estado}
            </Badge>
          </Inline>
          <span className={`text-sm ${t.estado === 'parado' ? 'text-destructive' : 'text-muted-foreground'}`}>{t.linha}</span>
          <span className="text-xs text-muted-foreground">
            {t.passos_feitos} de {t.passos.length} passos
            {t.mudou_em ? ` · mudou ${fmtRelative(t.mudou_em)}` : ''}
          </span>
        </Stack>
      </button>
    </li>
  );
}

// Agrupa pelo tipo de tarefa só quando a seção tem mais de um tipo (senão o grupo não diz nada).
function gruposDoTipo(tarefas: TarefaNaPagina[]): { rotulo: string | null; tarefas: TarefaNaPagina[] }[] {
  const tipos = new Set(tarefas.map((t) => t.projeto?.chave ?? ''));
  if (tipos.size <= 1) return [{ rotulo: null, tarefas }];
  const grupos = new Map<string, { rotulo: string | null; tarefas: TarefaNaPagina[] }>();
  for (const t of tarefas) {
    const chave = t.projeto?.chave ?? '';
    if (!grupos.has(chave)) grupos.set(chave, { rotulo: t.projeto?.rotulo ?? 'Outras', tarefas: [] });
    grupos.get(chave)?.tarefas.push(t);
  }
  return [...grupos.values()];
}

function Secao({ s, feitoDias, onAbrir }: { s: SecaoDeTarefas; feitoDias: number; onAbrir: (id: number) => void }) {
  const corpo =
    s.tarefas.length === 0 ? (
      <p className="py-2 text-sm text-muted-foreground">{(VAZIO[s.chave] ?? VAZIO_PARADO)(feitoDias)}</p>
    ) : (
      <Stack gap={3}>
        {gruposDoTipo(s.tarefas).map((g) => (
          <Stack key={g.rotulo ?? 'todas'} gap={0}>
            {g.rotulo && <h3 className="px-2 text-xs font-semibold uppercase text-muted-foreground">{g.rotulo}</h3>}
            <Stack asChild gap={0} divider>
              <ul>
                {g.tarefas.map((t) => (
                  <Linha key={t.id} t={t} onAbrir={onAbrir} />
                ))}
              </ul>
            </Stack>
          </Stack>
        ))}
      </Stack>
    );

  if (s.chave === 'feito') {
    return (
      <section data-contract="secao-feito">
        <details>
          <summary className="cursor-pointer text-sm font-semibold">
            Feito nos últimos {feitoDias} dias ({s.total})
          </summary>
          <div className="mt-2">{corpo}</div>
        </details>
      </section>
    );
  }

  return (
    <section data-contract={`secao-${s.chave}`}>
      <Stack gap={2}>
        <Inline gap={2}>
          <h2 className="text-sm font-semibold">{s.rotulo}</h2>
          {s.chave === 'precisa_de_voce' ? (
            <Badge variant={s.total > 0 ? 'warning' : 'neutral'}>{s.total}</Badge>
          ) : (
            <span className="text-sm text-muted-foreground">({s.total})</span>
          )}
        </Inline>
        {corpo}
      </Stack>
    </section>
  );
}

export default function MotorTarefas({ secoes, precisam_de_voce, total, feito_dias, abrir }: Props) {
  const erro = (usePage().props as { errors?: Record<string, string> }).errors?.trabalho ?? null;
  const [soQuePrecisa, setSoQuePrecisa] = useState(false);
  const [aberta, setAberta] = useState<number | null>(abrir);

  const todas = useMemo(() => secoes.flatMap((s) => s.tarefas), [secoes]);
  const tarefaAberta = todas.find((t) => t.id === aberta) ?? null;
  const visiveis = soQuePrecisa ? secoes.filter((s) => s.chave === 'precisa_de_voce') : secoes;
  const escondidas = total - precisam_de_voce;

  return (
    <>
      <PageHeader
        title="Tarefas do gerente"
        subtitle="O trabalho de vários passos que o gerente toca para você. O que precisa de você fica no topo."
        actions={
          <Button size="sm" variant="outline" asChild>
            <Link href="/forja/motor">Voltar às decisões</Link>
          </Button>
        }
        below={<ModuleTabs modulo="Jana" active="decisoes" />}
      />
      <div className="mx-auto max-w-3xl p-4">
        {erro && !tarefaAberta && (
          <p role="alert" className="mt-3 text-sm text-destructive">
            {erro}
          </p>
        )}

        {total === 0 ? (
          <Card data-contract="tarefas-vazio" className="mt-6">
            <CardContent className="pt-4 text-sm">
              <Stack gap={1}>
                <p className="font-medium">Nenhuma tarefa ainda.</p>
                <p className="text-muted-foreground">
                  Peça na conversa das decisões do dia, por exemplo: "cobra todos os vencidos acima de 30 dias". Cartão
                  de reposição que você aprovar também vira tarefa: o gerente acompanha até o estoque voltar.
                </p>
              </Stack>
            </CardContent>
          </Card>
        ) : (
          <Stack gap={6} className="mt-6">
            <Inline data-contract="filtro-precisa-de-mim" gap={2}>
              <Switch id="tarefas-so-precisa" checked={soQuePrecisa} onCheckedChange={(v) => setSoQuePrecisa(v === true)} />
              <label htmlFor="tarefas-so-precisa" className="text-sm">
                Só o que precisa de mim
              </label>
            </Inline>

            {visiveis.map((s) => (
              <Secao key={s.chave} s={s} feitoDias={feito_dias} onAbrir={setAberta} />
            ))}

            {soQuePrecisa && escondidas > 0 && (
              <p data-contract="tarefas-escondidas" className="text-xs text-muted-foreground">
                {escondidas === 1 ? '1 outra tarefa não precisa de você.' : `${escondidas} outras tarefas não precisam de você.`}{' '}
                <button type="button" className="underline" onClick={() => setSoQuePrecisa(false)}>
                  Mostrar tudo
                </button>
              </p>
            )}
          </Stack>
        )}
      </div>

      <DetalheDaTarefa tarefa={tarefaAberta} erro={erro} onFechar={() => setAberta(null)} />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
MotorTarefas.layout = (page: ReactNode) => (
  <AppShellV2 title="Tarefas do gerente" breadcrumbItems={[{ label: 'Jana' }, { label: 'Decisões do dia', href: '/forja/motor' }, { label: 'Tarefas' }]}>{page}</AppShellV2>
);
