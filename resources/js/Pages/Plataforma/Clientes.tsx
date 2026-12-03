// @memcofre
//   tela: /plataforma/clientes
//   module: Plataforma (core)
//   stories: PR U2 (U2-01, U2-07, U2-08) · ADR 0469 · ADR 0305 (entrar na empresa só pelo Suporte, com registro)
//   permissao: superadmin
//
// Clientes da plataforma: a empresa, o tipo (associação, clínica ou empresa), quando nasceu e QUANTAS
// pessoas ela cuida — o número, nunca quem. Entrar na empresa é pelo Suporte, que pede o motivo e
// registra o acesso (aba Acessos).
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Search } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import AbasDaPlataforma from '@/Components/shared/AbasDaPlataforma';
import EmptyState from '@/Components/shared/EmptyState';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

interface Cliente { id: number; nome: string; tipo: 'associacao' | 'clinica' | 'empresa' | string; criada_em: string | null; pessoas: number | null }
interface Props { busca: string; clientes: Cliente[]; total: number; pagina: number; paginas: number }

const TIPO: Record<string, string> = { associacao: 'Associação', clinica: 'Clínica', empresa: 'Empresa' };
const PESSOAS: Record<string, [string, string]> = { associacao: ['associado ativo', 'associados ativos'], clinica: ['paciente', 'pacientes'] };
const pessoas = (n: number, tipo: string) => `${n} ${PESSOAS[tipo]?.[n === 1 ? 0 : 1] ?? ''}`.trim();
const dataBr = (iso: string | null) => (iso ? iso.split('-').reverse().join('/') : '—');

export default function PlataformaClientes({ busca, clientes, total, pagina, paginas }: Props) {
  const [texto, setTexto] = useState(busca);
  const buscar = (e: FormEvent) => {
    e.preventDefault();
    router.get('/plataforma/clientes', texto.trim() ? { busca: texto.trim() } : {}, { preserveState: true });
  };
  const ir = (p: number) => router.get('/plataforma/clientes', { ...(busca ? { busca } : {}), pagina: p }, { preserveState: true });

  return (
    <div data-screen-label="Plataforma · Clientes">
      <PageHeader title="Clientes" below={<AbasDaPlataforma ativa="clientes" />} />
      <Stack gap={4} className="p-4 text-base" data-u2-corpo="">
        <form onSubmit={buscar} role="search" aria-label="Buscar cliente">
          <Inline gap={2} align="end" wrap>
            <Stack gap={1} className="w-full max-w-md">
              <Label variant="shadcn" htmlFor="busca-cliente" className="text-base">Nome da empresa</Label>
              <Input id="busca-cliente" variant="shadcn" className="h-11 text-base md:text-base" value={texto} onChange={(e) => setTexto(e.target.value)} placeholder="Ex.: Associação de Joinville" />
            </Stack>
            <Button type="submit" className="min-h-11 text-base"><Search className="size-4" aria-hidden="true" /> Buscar</Button>
          </Inline>
        </form>
        <p className="text-base text-muted-foreground" role="status">{total === 1 ? '1 cliente' : `${total} clientes`}{busca ? ` com “${busca}”` : ''}</p>

        {clientes.length === 0 ? (
          <EmptyState
            icon="search"
            variant="search"
            title={busca ? 'Nenhum cliente com esse nome' : 'Nenhum cliente ainda'}
            description={busca ? 'Confira a grafia ou busque por uma parte do nome.' : 'Quando uma associação ou clínica se cadastrar, ela aparece aqui.'}
            action={busca ? <Button variant="outline" className="min-h-11" onClick={() => router.get('/plataforma/clientes')}>Ver todos os clientes</Button> : undefined}
          />
        ) : (
          <table className="w-full text-base" data-contract="clientes">
            <caption className="sr-only">Clientes da plataforma</caption>
            <thead>
              <tr className="text-left text-muted-foreground">
                <th scope="col" className="py-2 font-medium">Empresa</th>
                <th scope="col" className="py-2 font-medium">Tipo</th>
                <th scope="col" className="py-2 font-medium">Desde</th>
                <th scope="col" className="py-2 text-right font-medium">Pessoas cuidadas</th>
                <th scope="col" className="py-2"><span className="sr-only">Ação</span></th>
              </tr>
            </thead>
            <tbody>
              {clientes.map((c) => (
                <tr key={c.id} className="border-t border-border">
                  <td className="py-2 pr-3 font-medium">{c.nome}</td>
                  <td className="py-2 pr-3">{TIPO[c.tipo] ?? c.tipo}</td>
                  <td className="py-2 pr-3 tabular-nums">{dataBr(c.criada_em)}</td>
                  <td className="py-2 pr-3 text-right tabular-nums">{c.pessoas === null ? '—' : pessoas(c.pessoas, c.tipo)}</td>
                  <td className="py-2 text-right">
                    <a href={`/suporte/empresas/${c.id}`} className="inline-flex min-h-11 items-center px-2 text-base text-primary underline-offset-4 hover:underline">
                      Entrar com registro<span className="sr-only"> em {c.nome}</span>
                    </a>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}

        {paginas > 1 && (
          <Inline gap={2} justify="between" aria-label="Páginas">
            <Button variant="outline" className="min-h-11" disabled={pagina <= 1} onClick={() => ir(pagina - 1)}>Anterior</Button>
            <span className="text-base text-muted-foreground">Página {pagina} de {paginas}</span>
            <Button variant="outline" className="min-h-11" disabled={pagina >= paginas} onClick={() => ir(pagina + 1)}>Próxima</Button>
          </Inline>
        )}
      </Stack>
    </div>
  );
}

PlataformaClientes.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
