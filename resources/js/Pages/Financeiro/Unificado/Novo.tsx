import AppShellV2 from '@/Layouts/AppShellV2';
import type { ReactNode } from 'react';
import { Head, Link } from '@inertiajs/react';
import { ArrowDownCircle, ArrowUpCircle, ArrowRight } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import { Card, CardContent } from '@/Components/ui/card';
import { Grid, Inline } from '@/Components/layout';

interface Props {
  tipos?: Array<{ value: string; label: string }>;
}

// UC-NOV-01 (QA 2026-12-10): os dois cartões apontavam para /financeiro/contas-receber/novo
// e /financeiro/contas-pagar/novo, que deixaram de existir quando as telas antigas viraram
// abas da Visão unificada (#12185/#12187) — clicar dava 404. Agora levam à Visão unificada
// com a gaveta de criar já aberta no tipo escolhido (o mesmo `TituloCreateSheet` do
// "+ Novo título"), que é o caminho de criação que o charter da Unificada manda usar.
export const OPCOES = [
  {
    href: '/financeiro/unificado?novo=receber',
    icon: ArrowDownCircle,
    tom: 'text-success-fg bg-success-soft',
    title: 'Conta a receber',
    desc: 'Dinheiro que vai entrar: venda, serviço, mensalidade.',
  },
  {
    href: '/financeiro/unificado?novo=pagar',
    icon: ArrowUpCircle,
    tom: 'text-destructive-fg bg-destructive-soft',
    title: 'Conta a pagar',
    desc: 'Dinheiro que vai sair: fornecedor, despesa, imposto.',
  },
] as const;

export default function Novo(_props: Props) {
  return (
    <>
      <Head title="Novo lançamento — Financeiro" />
      <PageHeader
        title="Novo lançamento"
        subtitle="Escolha o tipo. O formulário abre na Visão unificada, já no tipo certo."
        below={<FinanceiroAbas active="unificado" />}
      />
      <div className="mx-auto max-w-3xl px-4 py-6">
        <Grid cols={1} gap={4} className="sm:grid-cols-2">
          {OPCOES.map((o) => (
            <Link
              key={o.href}
              href={o.href}
              className="group rounded-lg focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
              <Card className="h-full transition-colors group-hover:border-primary group-focus-visible:border-primary">
                <CardContent className="py-6">
                  <Inline gap={0} justify="center" className={`h-10 w-10 rounded-lg ${o.tom}`}>
                    <o.icon className="h-5 w-5" aria-hidden />
                  </Inline>
                  <Inline gap={1} className="mt-3 text-lg font-semibold text-foreground group-hover:text-primary">
                    {o.title}
                    <ArrowRight className="h-4 w-4 opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100" aria-hidden />
                  </Inline>
                  <p className="mt-1 text-sm text-muted-foreground">{o.desc}</p>
                </CardContent>
              </Card>
            </Link>
          ))}
        </Grid>
        <p className="mt-4 text-center text-[12px] text-muted-foreground">
          Atalho na Visão unificada: <kbd className="rounded border border-border bg-muted px-1 font-mono text-[11px]">N</kbd> abre
          uma conta a receber e <kbd className="rounded border border-border bg-muted px-1 font-mono text-[11px]">P</kbd> uma conta a pagar.
        </p>
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Novo.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
