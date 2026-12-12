import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link } from '@inertiajs/react';
import { CheckSquare, Clock, FileClock, Upload, ArrowRight } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import { Card, CardContent } from '@/Components/ui/card';
import { useBusiness, useAuth } from '@/Hooks/usePageProps';

const SECOES = [
  { href: '/ponto/aprovacoes', icon: CheckSquare, label: 'Aprovações', desc: 'Pendências de ajuste e abono.' },
  { href: '/ponto/banco-horas', icon: Clock, label: 'Banco de horas', desc: 'Saldo de horas por colaborador.' },
  { href: '/ponto/espelho', icon: FileClock, label: 'Espelho de ponto', desc: 'Marcações por período.' },
  { href: '/ponto/importacoes', icon: Upload, label: 'Importações', desc: 'Arquivos AFD do relógio.' },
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
      <div className="mx-auto max-w-4xl px-4 py-8">

        <div className="grid gap-4 sm:grid-cols-2">
          {SECOES.map((s) => (
            <Link
              key={s.href}
              href={s.href}
              className="group rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              <Card className="h-full transition-colors hover:border-primary">
                <CardContent className="flex items-start gap-3 py-5">
                  <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-primary/10 text-primary">
                    <s.icon className="h-5 w-5" aria-hidden />
                  </span>
                  <div className="min-w-0">
                    <div className="flex items-center gap-1 font-semibold text-foreground group-hover:text-primary">
                      {s.label}
                      <ArrowRight className="h-4 w-4 opacity-0 transition-opacity group-hover:opacity-100" aria-hidden />
                    </div>
                    <p className="mt-1 text-sm text-muted-foreground">{s.desc}</p>
                  </div>
                </CardContent>
              </Card>
            </Link>
          ))}
        </div>
      </div>
    </AppShellV2>
  );
}
