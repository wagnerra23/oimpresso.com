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
import { router, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline } from '@/Components/layout';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import { useConfirmar, type PedidoDeConfirmacao } from './_components/ConfirmarAcao';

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

function LinhaFicha({ f, pedir }: { f: FichaEmpresa; pedir: (p: PedidoDeConfirmacao) => void }) {
  const vinculo = useForm({ business_id: '' });
  const erroId = `empresa-${f.id}-erro`;

  const vincular = (e: FormEvent) => {
    e.preventDefault();
    vinculo.post(`/associacoes/empresas/${f.id}/vinculo`, { preserveScroll: true });
  };

  // Desfazer o vínculo tira a associação da empresa dela: pede confirmação no AlertDialog do DS
  // (um clique solto num botão fantasma desfazia na hora, sem dizer o que acontece depois).
  const desfazer = () => pedir({
    titulo: `Desfazer o vínculo de ${f.nome}?`,
    descricao: 'A associação fica sem empresa própria até ser vinculada de novo pelo número da empresa. Os dados da empresa não são apagados.',
    rotulo: 'Desfazer vínculo',
    destrutiva: true,
    aoConfirmar: () => router.delete(`/associacoes/empresas/${f.id}/vinculo`, { preserveScroll: true }),
  });

  return (
    <li className="py-3 text-sm" aria-label={f.nome}>
      <Inline justify="between" gap={3} wrap>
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
          <Button size="sm" variant="ghost" className="min-h-11 sm:min-h-0" onClick={desfazer} aria-label={`Desfazer o vínculo de ${f.nome}`}>Desfazer vínculo</Button>
        </Inline>
      )}

      {f.empresa_id === null && (
        <form onSubmit={vincular} className="mt-2">
          <Inline gap={2} wrap>
            <Input
              className="w-full sm:w-40"
              inputMode="numeric"
              placeholder="Nº da empresa"
              aria-label={`Número da empresa de ${f.nome}`}
              aria-invalid={vinculo.errors.business_id ? true : undefined}
              aria-describedby={vinculo.errors.business_id ? erroId : undefined}
              value={vinculo.data.business_id}
              onChange={(e) => vinculo.setData('business_id', e.target.value)}
            />
            <Button size="sm" type="submit" className="min-h-11 sm:min-h-0" disabled={vinculo.processing || vinculo.data.business_id.trim() === ''}>
              {vinculo.processing ? 'Vinculando…' : 'Vincular empresa'}
            </Button>
            <a className="text-xs underline underline-offset-4" href={`/associacoes/${f.id}/dossie`}>Criar empresa (no dossiê)</a>
          </Inline>
          {vinculo.errors.business_id && <p id={erroId} role="alert" className="mt-1 text-destructive">{vinculo.errors.business_id}</p>}
        </form>
      )}
    </li>
  );
}

export default function EmpresasDasAssociacoes({ fichas }: Props) {
  const [pedir, dialogo] = useConfirmar();
  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader title="Empresas das associações" subtitle="Cada associação tem a sua empresa; a plataforma vê só os números" />
      </div>

      <div data-contract="conteudo" className="mt-6">
        <Card>
          <CardHeader><CardTitle id="empresas-titulo">Associações</CardTitle></CardHeader>
          <CardContent>
            <DeferredComErro data="fichas" titulo="Não foi possível carregar as associações." fallback={<Skeleton className="h-40 w-full" role="status" aria-busy="true" aria-label="Carregando as associações" />}>
              {(fichas ?? []).length === 0 ? (
                <p className="text-sm text-muted-foreground">
                  Nenhuma associação cadastrada.{' '}
                  <a className="font-medium text-primary underline-offset-4 hover:underline" href="/associacoes/lista">Cadastrar na lista de associações</a>
                </p>
              ) : (
                <ul className="divide-y divide-border" aria-labelledby="empresas-titulo">
                  {(fichas ?? []).map((f) => <LinhaFicha key={f.id} f={f} pedir={pedir} />)}
                </ul>
              )}
            </DeferredComErro>
          </CardContent>
        </Card>
      </div>
      {dialogo}
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
EmpresasDasAssociacoes.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
