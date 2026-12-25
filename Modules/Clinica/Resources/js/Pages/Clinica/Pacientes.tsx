// @memcofre
//   tela: /clinica/pacientes
//   module: Clinica
//   stories: PR U2 (U2-01, U2-02, U2-06, U2-07) · UC-CLILIS-01..02
//   permissao: clinica.pacientes.ver (todos os níveis). Abrir a ficha: clinica.clinico.ver (Recepção não)
//
// Pacientes da clínica, com busca por nome, CPF ou telefone. Só dado de cadastro e de agenda: a
// Recepção usa a mesma lista para marcar consulta, e nunca vê a ficha clínica. Celular primeiro.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { CalendarPlus, ChevronRight, Search, UserRound, X } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import Paginas, { type PaginaAtual } from '@/Components/shared/Paginas';
import { Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { BOTAO, CAMPO } from './_components/celular';

interface Paciente { id: number; nome: string; celular_final: string | null; proxima: string | null }
interface Props { busca: string; pacientes: Paciente[]; paginacao: PaginaAtual; pode: { clinico: boolean; agenda: boolean } }

const quando = (iso: string) => `${iso.slice(8, 10)}/${iso.slice(5, 7)} às ${iso.slice(11, 16)}`;

export default function ClinicaPacientes({ busca, pacientes, paginacao, pode }: Props) {
  const [texto, setTexto] = useState(busca);
  const buscar = (e: FormEvent) => {
    e.preventDefault();
    router.get('/clinica/pacientes', texto.trim() ? { busca: texto.trim() } : {}, { preserveState: true, replace: true });
  };
  const limpar = () => { setTexto(''); router.get('/clinica/pacientes', {}, { replace: true }); };

  return (
    <div data-screen-label="Clínica · Pacientes">
      <PageHeader
        title="Pacientes"
        actions={pode.agenda ? <Button asChild className={BOTAO}><Link href="/clinica/consultas?novo=1"><CalendarPlus className="size-4" aria-hidden="true" /> Marcar consulta</Link></Button> : undefined}
      />
      <Stack gap={4} className="mx-auto w-full max-w-2xl p-4 text-base" data-u2-corpo="">
        <form onSubmit={buscar} role="search" aria-label="Buscar paciente">
          <Label variant="shadcn" htmlFor="busca-paciente" className="text-base">Nome, CPF ou telefone</Label>
          <div className="mt-1 flex gap-2">
            <Input id="busca-paciente" variant="shadcn" className={CAMPO} value={texto} onChange={(e) => setTexto(e.target.value)} inputMode="search" autoComplete="off" />
            <Button type="submit" className={BOTAO}><Search className="size-4" aria-hidden="true" /> Buscar</Button>
          </div>
        </form>

        {pacientes.length === 0 ? (
          <div className="rounded-lg border border-dashed border-border p-4" data-contract="pacientes-vazio">
            {busca ? (
              <>
                <p className="font-medium">Ninguém encontrado com “{busca}”.</p>
                <p className="text-muted-foreground">Confira a grafia, tente só o primeiro nome ou os últimos números do celular.</p>
                <div className="mt-3 flex flex-wrap gap-2">
                  <Button variant="outline" className={BOTAO} onClick={limpar}><X className="size-4" aria-hidden="true" /> Limpar a busca</Button>
                  {pode.agenda && <Button asChild className={BOTAO}><Link href="/clinica/consultas?novo=1"><CalendarPlus className="size-4" aria-hidden="true" /> Marcar para um paciente novo</Link></Button>}
                </div>
              </>
            ) : (
              <>
                <p className="font-medium">Nenhum paciente ainda.</p>
                <p className="text-muted-foreground">
                  {pode.agenda
                    ? 'Marque a primeira consulta: o paciente entra na clínica junto. Quem for indicado pela associação também aparece aqui.'
                    : 'Quando a recepção marcar uma consulta ou um paciente indicar a clínica, ele aparece aqui.'}
                </p>
                {pode.agenda && <Button asChild className={`mt-3 ${BOTAO}`}><Link href="/clinica/consultas?novo=1"><CalendarPlus className="size-4" aria-hidden="true" /> Marcar a primeira consulta</Link></Button>}
              </>
            )}
          </div>
        ) : (
          <>
            <p className="text-muted-foreground" role="status">{paginacao.total === 1 ? '1 paciente' : `${paginacao.total} pacientes`}{busca ? ` com “${busca}”` : ''}</p>
            <ul aria-label="Pacientes" className="flex flex-col divide-y divide-border rounded-lg border border-border">
              {pacientes.map((p) => (
                <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                  <div className="min-w-0">
                    <p className="flex items-center gap-2 font-medium"><UserRound className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" /> {p.nome}</p>
                    <p className="text-muted-foreground">
                      {[p.celular_final && `celular final ${p.celular_final}`, p.proxima ? `próxima consulta ${quando(p.proxima)}` : 'sem consulta marcada'].filter(Boolean).join(' · ')}
                    </p>
                  </div>
                  <div className="flex gap-2">
                    {pode.agenda && (
                      <Button asChild variant="outline" className={BOTAO}>
                        <Link href={`/clinica/consultas?paciente=${p.id}`} aria-label={`Marcar consulta para ${p.nome}`}><CalendarPlus className="size-4" aria-hidden="true" /> Marcar</Link>
                      </Button>
                    )}
                    {pode.clinico && (
                      <Button asChild className={BOTAO}>
                        <Link href={`/clinica/pacientes/${p.id}`} aria-label={`Abrir a ficha de ${p.nome}`}>Ficha <ChevronRight className="size-4" aria-hidden="true" /></Link>
                      </Button>
                    )}
                  </div>
                </li>
              ))}
            </ul>
            <Paginas de={paginacao} rotulo="pacientes" />
          </>
        )}
      </Stack>
    </div>
  );
}

ClinicaPacientes.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
