// /forja/motor/conferencia: conferir as cobranças antes de cobrar (motor fase 4, ADR 0496 e 0497).
//
// Lista os títulos a receber em aberto que parecem errados, agrupados por motivo, com a
// explicação em palavras simples. O motor não cobra nenhum título desta lista. Quem cuida
// do financeiro arruma o título no financeiro (link em cada linha) ou o dono diz "Está certo",
// com uma nota opcional: aquele motivo some daquele título, os outros motivos seguem.
//
// Nenhuma conta é feita aqui: tudo vem montado por regra do servidor (ConferenciaDeCobrancas).

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Textarea } from '@/Components/ui/textarea';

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
  motivos: Motivo[];
};

type Total = { motivo: string; rotulo: string; quantidade: number; valor: number };

type Props = {
  titulos: Titulo[];
  totais: Total[];
  geral: { quantidade: number; valor: number };
  conferidos: number;
  hoje: string;
};

const LIMITE_NOTA = 500;

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

const data = (iso: string) => {
  const [a, m, d] = iso.slice(0, 10).split('-');
  return `${d}/${m}/${a}`;
};

const plural = (n: number, um: string, varios: string) => `${n} ${n === 1 ? um : varios}`;

function LinhaTitulo({ t, m }: { t: Titulo; m: Motivo }) {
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
        <div className="flex flex-wrap gap-2">
          {t.href && (
            <Button size="sm" variant="outline" asChild>
              <a href={t.href}>Abrir no financeiro</a>
            </Button>
          )}
          <Button size="sm" variant="ghost" onClick={() => setAbrindo(true)}>
            Está certo
          </Button>
        </div>
      )}
    </li>
  );
}

export default function MotorConferencia({ titulos, totais, geral, conferidos }: Props) {
  const erros = (usePage().props as { errors?: Record<string, string> }).errors ?? {};
  const comMotivo = totais.filter((x) => x.quantidade > 0);

  return (
    <AppShellV2
      title="Conferir cobranças"
      breadcrumbItems={[{ label: 'Forja' }, { label: 'Decisões do dia', href: '/forja/motor' }, { label: 'Conferir cobranças' }]}
    >
      <div className="mx-auto max-w-4xl p-4">
        <PageHeader
          title="Conferir cobranças"
          subtitle="Títulos a receber que parecem errados. O sistema não cobra nenhum deles até alguém arrumar ou dizer que está certo."
          actions={
            <Button size="sm" variant="outline" asChild>
              <Link href="/forja/motor">Voltar às decisões</Link>
            </Button>
          }
        />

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
                        <LinhaTitulo key={t.id} t={t} m={t.motivos.find((m) => m.motivo === x.motivo) as Motivo} />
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
    </AppShellV2>
  );
}
