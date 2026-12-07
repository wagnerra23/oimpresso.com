// @memcofre
//   tela: /associacoes/empresas
//   module: Associacoes
//   stories: US-ASSOC-006 (UC-ASSOCE-00..05) · US-ASSOC-026
//   permissao: só superadmin fora da empresa de uma associação (a plataforma · ADR 0469)
//
// Empresa de cada associação (ADR 0464 · ADR 0469): cada associação é uma empresa; não existe mais
// rede nem adesão por código. A plataforma (superadmin) vê se cada associação já tem empresa
// própria, vincula pelo número da empresa (suporte) ou desfaz o vínculo; criar a empresa é no dossiê.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline } from '@/Components/layout';

interface FichaEmpresa {
  id: number;
  nome: string;
  cidade: string;
  situacao: string;
  empresa_id: number | null;
  empresa: string | null;
  vinculada_em: string | null;
  /** Termo de operador LGPD (US-ASSOC-006): aceito na versão atual? Só data e versão, sem texto. */
  contrato_operador?: { aceito: boolean; aceito_em: string | null; versao_aceita: string | null };
}

interface Props {
  fichas?: FichaEmpresa[];
}

const dataBR = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString('pt-BR');

function LinhaFicha({ f }: { f: FichaEmpresa }) {
  const vinculo = useForm({ business_id: '' });

  const vincular = (e: FormEvent) => {
    e.preventDefault();
    vinculo.post(`/associacoes/empresas/${f.id}/vinculo`, { preserveScroll: true });
  };

  const desfazer = () => router.delete(`/associacoes/empresas/${f.id}/vinculo`, { preserveScroll: true });

  return (
    <li className="py-3 text-sm">
      <Inline justify="between" gap={3}>
        <span>
          <span className="block font-medium">{f.nome}</span>
          <span className="block text-xs text-muted-foreground">{f.cidade}</span>
        </span>
        {f.empresa_id !== null ? (
          <Badge variant="success">Empresa própria · {f.empresa}{f.vinculada_em ? ` · desde ${dataBR(f.vinculada_em)}` : ''}</Badge>
        ) : (
          <Badge variant="neutral">Sem empresa própria</Badge>
        )}
      </Inline>
      {f.empresa_id !== null && (
        <span className="mt-1 block text-xs text-muted-foreground" data-contract="contrato-operador">
          {f.contrato_operador?.aceito
            ? `Termo de operador aceito${f.contrato_operador.aceito_em ? ` em ${dataBR(f.contrato_operador.aceito_em)}` : ''}`
            : f.contrato_operador?.versao_aceita
              ? 'Termo de operador: versão nova esperando o aceite da associação'
              : 'Termo de operador: a associação ainda não aceitou'}
        </span>
      )}

      {f.empresa_id !== null && (
        <Inline gap={2} className="mt-2">
          <Button size="sm" variant="ghost" onClick={desfazer}>Desfazer vínculo</Button>
        </Inline>
      )}

      {f.empresa_id === null && (
        <form onSubmit={vincular} className="mt-2">
          <Inline gap={2}>
            <Input
              className="w-40"
              inputMode="numeric"
              placeholder="Nº da empresa"
              aria-label="Número da empresa da associação"
              value={vinculo.data.business_id}
              onChange={(e) => vinculo.setData('business_id', e.target.value)}
            />
            <Button size="sm" type="submit" disabled={vinculo.processing}>Vincular empresa</Button>
            <a className="text-xs underline" href={`/associacoes/${f.id}/dossie`}>Criar empresa (no dossiê)</a>
          </Inline>
          {vinculo.errors.business_id && <p className="mt-1 text-destructive">{vinculo.errors.business_id}</p>}
        </form>
      )}
    </li>
  );
}

export default function EmpresasDasAssociacoes({ fichas }: Props) {
  return (
    <AppShellV2>
      <div data-contract="cabecalho">
        <PageHeader title="Empresas das associações" subtitle="Cada associação tem a sua empresa; a plataforma vê só os números" />
      </div>

      <div data-contract="conteudo" className="mt-6">
        <Card>
          <CardHeader><CardTitle>Associações</CardTitle></CardHeader>
          <CardContent>
            <Deferred data="fichas" fallback={<Skeleton className="h-40 w-full" />}>
              {(fichas ?? []).length === 0 ? (
                <p className="text-sm text-muted-foreground">Nenhuma associação cadastrada.</p>
              ) : (
                <ul className="divide-y divide-border">
                  {(fichas ?? []).map((f) => <LinhaFicha key={f.id} f={f} />)}
                </ul>
              )}
            </Deferred>
          </CardContent>
        </Card>
      </div>
    </AppShellV2>
  );
}
