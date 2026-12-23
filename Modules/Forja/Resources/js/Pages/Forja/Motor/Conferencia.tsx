// /forja/motor/conferencia: conferir as cobranças antes de cobrar (motor fase 4, ADR 0496 e 0497).
//
// Lista os títulos a receber em aberto que parecem errados, agrupados por motivo, com a
// explicação em palavras simples. O motor não cobra nenhum título desta lista. Quem cuida
// do financeiro arruma o título: o celular do cliente direto na linha (CelularNaConferencia) e
// valor, vencimento e título repetido no financeiro (link em cada linha). Só o dono diz
// "Está certo", com uma nota opcional: aquele motivo some daquele título, os outros seguem.
// O que cada pessoa pode fazer vem pronto do servidor em `pode` (a tela não mostra botão que dá 403).
//
// Nenhuma conta é feita aqui: tudo vem montado por regra do servidor (ConferenciaDeCobrancas).

import AppShellV2 from '@/Layouts/AppShellV2';
import { dadosDaTela } from '@/Lib/dados-da-tela';
import { Link, router, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Textarea } from '@/Components/ui/textarea';
import CelularNaConferencia from './_components/CelularNaConferencia';

type Motivo = { motivo: string; rotulo: string; explicacao: string };

type Titulo = {
  id: number;
  numero: string | null;
  cliente_id: number | null;
  cliente: string;
  vencimento: string;
  valor_total: number;
  valor_aberto: number;
  status: string;
  href: string | null;
  celular_editavel?: boolean;
  motivos: Motivo[];
};

type Pode = {
  papel: 'dono' | 'financeiro';
  marcar_certo: boolean;
  editar_celular: boolean;
  corrigir_no_financeiro: boolean;
};

const PODE_DONO: Pode = { papel: 'dono', marcar_certo: true, editar_celular: true, corrigir_no_financeiro: true };

type Total = { motivo: string; rotulo: string; quantidade: number; valor: number };

type Props = {
  titulos: Titulo[];
  totais: Total[];
  geral: { quantidade: number; valor: number };
  conferidos: number;
  hoje: string;
  pode?: Pode;
};

const LIMITE_NOTA = 500;

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

const data = (iso: string) => {
  const [a, m, d] = iso.slice(0, 10).split('-');
  return `${d}/${m}/${a}`;
};

const plural = (n: number, um: string, varios: string) => `${n} ${n === 1 ? um : varios}`;

function LinhaTitulo({ t, m, pode }: { t: Titulo; m: Motivo; pode: Pode }) {
  const [abrindo, setAbrindo] = useState(false);
  const [nota, setNota] = useState('');
  const [enviando, setEnviando] = useState(false);
  const outros = t.motivos.filter((x) => x.motivo !== m.motivo);

  const confirmar = () => {
    setEnviando(true);
    router.post(
      `/forja/motor/conferencia/${t.id}`,
      { motivo: m.motivo, nota: nota.trim() === '' ? null : nota.trim() },
      { preserveScroll: true, onFinish: () => setEnviando(false) },
    );
  };

  return (
    <li data-contract="linha-titulo" data-testid={`conferencia-${m.motivo}-${t.id}`} className="space-y-2 py-3">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="font-medium">{t.cliente}</p>
          <p className="text-xs text-muted-foreground">
            {t.numero ? `Título nº ${t.numero}` : `Título sem número (código ${t.id})`} · vence em {data(t.vencimento)}
          </p>
        </div>
        <div className="text-right">
          <p className="font-semibold">{brl(t.valor_aberto)}</p>
          {t.valor_total !== t.valor_aberto && (
            <p className="text-xs text-muted-foreground">de {brl(t.valor_total)}</p>
          )}
        </div>
      </div>

      <p className="text-sm">{m.explicacao}</p>
      {outros.length > 0 && (
        <p className="text-xs text-muted-foreground">
          Também aparece em: {outros.map((x) => x.rotulo.toLowerCase()).join(', ')}.
        </p>
      )}

      {abrindo ? (
        <div className="space-y-2">
          <Textarea
            value={nota}
            maxLength={LIMITE_NOTA}
            onChange={(e) => setNota(e.target.value)}
            placeholder="Se quiser, conte por que está certo. Ex.: combinado com o cliente para pagar em março."
            aria-label="Nota da conferência"
          />
          <div className="flex flex-wrap items-center gap-2">
            <Button size="sm" disabled={enviando} onClick={confirmar}>
              {enviando ? 'Salvando…' : 'Confirmar que está certo'}
            </Button>
            <Button size="sm" variant="ghost" disabled={enviando} onClick={() => setAbrindo(false)}>
              Voltar
            </Button>
            <span className="text-xs text-muted-foreground">
              {nota.length}/{LIMITE_NOTA}
            </span>
          </div>
        </div>
      ) : (
        <Stack gap={2}>
          {m.motivo === 'sem_celular' && t.celular_editavel && pode.editar_celular && (
            <CelularNaConferencia tituloId={t.id} cliente={t.cliente} />
          )}
          <Inline gap={2} wrap>
            {t.href && (
              <Button size="sm" variant="outline" asChild>
                <a href={t.href}>{pode.corrigir_no_financeiro ? 'Arrumar no financeiro' : 'Ver no financeiro'}</a>
              </Button>
            )}
            {pode.marcar_certo && (
              <Button size="sm" variant="ghost" onClick={() => setAbrindo(true)}>
                Está certo
              </Button>
            )}
          </Inline>
          {!pode.marcar_certo && (
            <p data-contract="so-o-dono" className="text-xs text-muted-foreground">
              Se este título está certo do jeito que está, avise o dono: só ele libera a cobrança assim.
            </p>
          )}
        </Stack>
      )}
    </li>
  );
}

export default function MotorConferencia({ titulos, totais, geral, conferidos, pode = PODE_DONO }: Props) {
  const erros = (usePage().props as { errors?: Record<string, string> }).errors ?? {};
  const comMotivo = totais.filter((x) => x.quantidade > 0);
  const dono = pode.papel === 'dono';

  return (
    <>
      <div className="mx-auto max-w-4xl p-4">
        <PageHeader
          title="Conferir cobranças"
          subtitle="Títulos a receber que parecem errados. O sistema não cobra nenhum deles até alguém arrumar ou o dono dizer que está certo."
          actions={
            dono ? (
              <Button size="sm" variant="outline" asChild>
                <Link href="/forja/motor">Voltar às decisões</Link>
              </Button>
            ) : (
              <Button size="sm" variant="outline" asChild>
                <a href="/financeiro/unificado?lente=receber">Ir para o financeiro</a>
              </Button>
            )
          }
        />

        {!dono && (
          <Alert data-contract="o-que-voce-pode" className="mt-3">
            <AlertTitle>O que você pode fazer aqui</AlertTitle>
            <AlertDescription>
              <ul className="list-disc space-y-1 pl-4">
                {pode.editar_celular ? (
                  <li>Cliente sem celular: digite o celular na linha e salve.</li>
                ) : (
                  <li>Cliente sem celular: peça a quem edita clientes para cadastrar o celular.</li>
                )}
                {pode.corrigir_no_financeiro ? (
                  <li>
                    Valor, vencimento e título repetido: clique em Arrumar no financeiro, abra o título e corrija. Título
                    repetido se cancela lá.
                  </li>
                ) : (
                  <li>
                    Valor, vencimento e título repetido: você vê o título no financeiro, mas para corrigir precisa da
                    permissão de editar lançamentos. Peça ao dono.
                  </li>
                )}
                <li>Quando o título fica certo, ele sai desta lista sozinho e o sistema volta a cobrar.</li>
                <li>Dizer que um título está certo do jeito que está é decisão do dono.</li>
              </ul>
            </AlertDescription>
          </Alert>
        )}

        {erros.conferencia && (
          <p role="alert" className="mt-3 text-sm text-destructive">
            {erros.conferencia}
          </p>
        )}

        {geral.quantidade === 0 ? (
          <Card data-contract="vazio" className="mt-6">
            <CardContent className="space-y-1 pt-4 text-sm">
              <p className="font-medium">Nenhuma cobrança suspeita.</p>
              <p className="text-muted-foreground">
                Os títulos a receber em aberto passaram em todas as conferências. O sistema pode sugerir as cobranças
                normalmente.
              </p>
            </CardContent>
          </Card>
        ) : (
          <>
            <section data-contract="totais" className="mt-6 space-y-3">
              <Card>
                <CardContent className="pt-4">
                  <p className="text-xs text-muted-foreground">Para conferir</p>
                  <p className="text-lg font-semibold">{plural(geral.quantidade, 'título', 'títulos')}</p>
                  <p className="text-xs text-muted-foreground">{brl(geral.valor)} em aberto, fora das cobranças</p>
                </CardContent>
              </Card>
              <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {comMotivo.map((x) => (
                  <a
                    key={x.motivo}
                    href={`#motivo-${x.motivo}`}
                    className="rounded-lg border border-border p-3 text-sm hover:bg-muted"
                  >
                    <p className="font-medium">{x.rotulo}</p>
                    <p className="text-xs text-muted-foreground">
                      {plural(x.quantidade, 'título', 'títulos')} · {brl(x.valor)}
                    </p>
                  </a>
                ))}
              </div>
              <p className="text-xs text-muted-foreground">
                Um título pode aparecer em mais de um motivo. O total de cima conta cada título uma vez só.
              </p>
            </section>

            {comMotivo.map((x) => {
              const doMotivo = titulos.filter((t) => t.motivos.some((m) => m.motivo === x.motivo));
              return (
                <Card key={x.motivo} id={`motivo-${x.motivo}`} data-contract="grupo-motivo" className="mt-6">
                  <CardHeader className="pb-0">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <CardTitle className="text-base">{x.rotulo}</CardTitle>
                      <Badge variant="warning">{plural(x.quantidade, 'título', 'títulos')}</Badge>
                    </div>
                  </CardHeader>
                  <CardContent>
                    <ul className="divide-y divide-border">
                      {doMotivo.map((t) => (
                        <LinhaTitulo
                          key={t.id}
                          t={t}
                          m={t.motivos.find((m) => m.motivo === x.motivo) as Motivo}
                          pode={pode}
                        />
                      ))}
                    </ul>
                  </CardContent>
                </Card>
              );
            })}
          </>
        )}

        {conferidos > 0 && (
          <p data-contract="conferidos" className="mt-6 text-xs text-muted-foreground">
            {conferidos === 1
              ? '1 motivo já foi conferido e marcado como certo, e não aparece mais.'
              : `${conferidos} motivos já foram conferidos e marcados como certos, e não aparecem mais.`}
          </p>
        )}
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
MotorConferencia.layout = (page: ReactNode) => {
  const { pode = PODE_DONO } = dadosDaTela<Props>(page);
  return (
    <AppShellV2
      title="Conferir cobranças"
      breadcrumbItems={
        pode.papel === 'dono'
          ? [{ label: 'Jana' }, { label: 'Decisões do dia', href: '/forja/motor' }, { label: 'Conferir cobranças' }]
          : [{ label: 'Financeiro', href: '/financeiro/unificado' }, { label: 'Conferir cobranças' }]
      }
    >
      {page}
    </AppShellV2>
  );
};
