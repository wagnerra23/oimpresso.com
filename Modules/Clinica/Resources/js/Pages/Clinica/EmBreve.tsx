// @memcofre
//   tela: /clinica/{agenda|lembretes|financeiro|nfse}
//   module: Clinica
//   stories: US-CLIN-005 (UC-CLIPLN-01..02) · PR C4 (C4-07)
//   permissao: clinica.agenda (agenda, lembretes) · clinica.financeiro (financeiro, nfse) · pedir aviso: clinica.plano
//
// Recurso do plano de gestão no plano Grátis: mostra o que a clínica ganha, sem preço e sem cobrar,
// com "Quero saber quando sair". O prontuário continua livre — esta tela nunca bloqueia nada clínico.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Bell, Sparkles } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { chamar, mensagemDeErro } from './_components/api';

interface Recurso { chave: string; titulo: string; ganho: string }
interface Props {
  recurso: Recurso;
  planos: { gratis: { nome: string; resumo: string }; pagos: { chave: string; nome: string; resumo: string; recursos: Recurso[] }[] };
  interessado: boolean;
  pode_pedir: boolean;
}

export default function ClinicaEmBreve({ recurso, planos, interessado: inicial, pode_pedir }: Props) {
  const [interessado, setInteressado] = useState(inicial);
  const [msg, setMsg] = useState<string | null>(null);
  const gestao = planos.pagos[0];
  const pedir = async () => {
    const r = await chamar('POST', '/clinica/interesse', { plano: 'gestao', recurso: recurso.chave });
    if (!r.ok) return setMsg(mensagemDeErro(r.json));
    setInteressado(true);
  };

  return (
    <div data-screen-label="Clínica · Em breve">
      <PageHeader title={recurso.titulo} subtitle={`Plano ${gestao?.nome ?? 'Gestão'} · em breve`} />
      <Stack gap={4} className="mx-auto w-full max-w-2xl p-4 text-base" data-u2-corpo="">
        <section className="rounded-lg border border-border p-4" data-contract="ganho">
          <p className="flex items-center gap-2 text-base font-semibold"><Sparkles className="size-4" aria-hidden="true" /> O que a clínica ganha</p>
          <p className="mt-1 text-base">{recurso.ganho}</p>
          <ul className="mt-3 flex flex-col gap-1 text-base text-muted-foreground">
            {gestao?.recursos.map((r) => <li key={r.chave}>{r.titulo}: {r.ganho}</li>)}
          </ul>
        </section>
        <p className="text-base text-muted-foreground" data-contract="prontuario-livre">
          O prontuário e tudo o que é clínico seguem no plano {planos.gratis.nome}, sem prazo. <Link href="/clinica" className="inline-flex min-h-11 items-center underline underline-offset-4">Voltar para Hoje</Link>
        </p>
        {msg && <p role="alert" className="text-base">{msg}</p>}
        {pode_pedir && (interessado ? (
          <p role="status" className="rounded-lg border border-border bg-muted p-3 text-base" data-contract="interessado">Anotado: avisamos quando o plano {gestao?.nome} sair.</p>
        ) : (
          <Button onClick={pedir} className="min-h-11 text-base" data-contract="quero-saber"><Bell className="size-4" aria-hidden="true" /> Quero saber quando sair</Button>
        ))}
      </Stack>
    </div>
  );
}

ClinicaEmBreve.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;