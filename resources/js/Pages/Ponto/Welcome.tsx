import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, BarChart3, CheckSquare, Clock, FileClock, FileText, LayoutDashboard, MessageSquareWarning, Upload, Users } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import { Card, CardContent } from '@/Components/ui/card';
import { useBusiness, useAuth } from '@/Hooks/usePageProps';

// Só links estáticos (UC-PWEL-01: a porta de entrada não carrega dado de ponto). Agrupados pelo que a
// pessoa vai fazer — antes eram 4 de 10 áreas, e Intercorrências/Colaboradores/Relatórios só se achavam
// pelo menu.
const GRUPOS = [
  {
    titulo: 'Dia a dia',
    secoes: [
      { href: '/ponto', icon: LayoutDashboard, label: 'Painel do ponto', desc: 'Quem está presente agora e o que pede atenção hoje.' },
      { href: '/ponto/aprovacoes', icon: CheckSquare, label: 'Aprovações', desc: 'Pendências de ajuste e abono para decidir.' },
      { href: '/ponto/intercorrencias', icon: MessageSquareWarning, label: 'Intercorrências', desc: 'Atestados, esquecimentos e ajustes registrados.' },
    ],
  },
  {
    titulo: 'Fechar o mês',
    secoes: [
      { href: '/ponto/espelho', icon: FileClock, label: 'Espelho de ponto', desc: 'Marcações e apuração por colaborador e mês.' },
      { href: '/ponto/banco-horas', icon: Clock, label: 'Banco de horas', desc: 'Saldo de horas por colaborador.' },
      { href: '/ponto/relatorios', icon: BarChart3, label: 'Relatórios', desc: 'AFD, AEJ, espelho e relatórios gerenciais.' },
    ],
  },
  {
    titulo: 'Cadastros e arquivos',
    secoes: [
      { href: '/ponto/colaboradores', icon: Users, label: 'Colaboradores', desc: 'Quem controla ponto, escala e banco de horas.' },
      { href: '/ponto/escalas', icon: FileText, label: 'Escalas', desc: 'Jornadas, turnos e carga horária.' },
      { href: '/ponto/importacoes', icon: Upload, label: 'Importações', desc: 'Arquivos AFD do relógio de ponto.' },
    ],
  },
];

// Controller renderiza 'Ponto/Welcome' SEM props — business/usuário vêm dos
// shared props via hooks (igual a versão original desta tela).
export default function PontoWelcome() {
  const business = useBusiness();
  const auth = useAuth();
  const userName = auth.user?.name ?? null;
  const businessName = business?.name ?? null;
  return (
    <AppShellV2>
      <Head title="Ponto — Início" />
      {/* PageHeader canon (ADR 0189) no lugar do `shared/PageHeader` congelado — mesmo
          título, ícone e saudação; só a peça muda. */}
      <PageHeader
        leading={
          <span aria-hidden className="mr-2 inline-flex translate-y-[1px] align-middle text-muted-foreground">
            <Icon name="clock" size={18} strokeWidth={1.8} />
          </span>
        }
        title="Ponto eletrônico"
        subtitle={
          userName
            ? `Olá, ${userName}. Acesse as áreas do controle de ponto${businessName ? ` de ${businessName}` : ''}.`
            : 'Acesse as áreas do controle de ponto.'
        }
      />
      <div className="mx-auto max-w-5xl px-4 py-8">

        <div className="space-y-6">
          {GRUPOS.map((g, gi) => (
            <section key={g.titulo} aria-labelledby={`ponto-hub-${gi}`}>
              <h2 id={`ponto-hub-${gi}`} className="mb-2 text-xs font-semibold uppercase tracking-[0.07em] text-muted-foreground">
                {g.titulo}
              </h2>
              <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {g.secoes.map((s) => (
                  <li key={s.href}>
                    <Link
                      href={s.href}
                      className="group block h-full rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                    >
                      <Card className="h-full transition-colors hover:border-primary group-focus-visible:border-primary">
                        <CardContent className="flex items-start gap-3 py-4">
                          <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-primary/10 text-primary">
                            <s.icon className="h-5 w-5" aria-hidden />
                          </span>
                          <div className="min-w-0">
                            <div className="flex items-center gap-1 font-semibold text-foreground group-hover:text-primary">
                              {s.label}
                              <ArrowRight className="h-4 w-4 opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100" aria-hidden />
                            </div>
                            <p className="mt-1 text-sm text-muted-foreground">{s.desc}</p>
                          </div>
                        </CardContent>
                      </Card>
                    </Link>
                  </li>
                ))}
              </ul>
            </section>
          ))}
        </div>
      </div>
    </AppShellV2>
  );
}
