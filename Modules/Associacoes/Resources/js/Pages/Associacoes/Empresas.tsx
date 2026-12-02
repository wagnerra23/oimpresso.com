// @memcofre
//   tela: /associacoes/empresas
//   module: Associacoes
//   stories: US-ASSOC-006 (UC-ASSOCE-00..05)
//   permissao: associacoes.access · gravar exige associacoes.editar · lado da rede exige associacoes.rede · vincular direto exige superadmin
//
// Empresa de cada associação (ADR 0464): cada associação é uma empresa, a rede vê só o agregado.
// Uma tela, três papéis — o servidor diz qual:
//  - rede: lista as associações-membro, gera o código de adesão, desfaz o vínculo (superadmin vincula direto);
//  - associacao: mostra a que rede a empresa pertence;
//  - avulsa: digita o código que a rede enviou.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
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
  codigo_ate: string | null;
}

interface Props {
  papel: 'rede' | 'associacao' | 'avulsa';
  pode_editar: boolean;
  pode_rede: boolean;
  superadmin: boolean;
  validade_dias: number;
  rede: { nome: string; vinculada_em: string | null } | null;
  fichas?: FichaEmpresa[];
}

const dataBR = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString('pt-BR');
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

function LinhaFicha({ f, podeGravar, superadmin, validade }: { f: FichaEmpresa; podeGravar: boolean; superadmin: boolean; validade: number }) {
  const [codigo, setCodigo] = useState<{ codigo: string; expira_em: string } | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const vinculo = useForm({ business_id: '' });

  const gerar = async () => {
    setErro(null);
    const res = await fetch(`/associacoes/empresas/${f.id}/codigo`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    });
    const corpo = await res.json().catch(() => ({}));
    if (!res.ok) {
      setErro(corpo.erro ?? 'Não foi possível gerar o código.');
      return;
    }
    setCodigo(corpo);
  };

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
          <Badge variant="success">Empresa própria · {f.empresa}</Badge>
        ) : f.codigo_ate ? (
          <Badge variant="info">Código enviado · vale até {dataBR(f.codigo_ate)}</Badge>
        ) : (
          <Badge variant="neutral">Sem empresa própria</Badge>
        )}
      </Inline>

      {podeGravar && (
        <Inline gap={2} className="mt-2">
          {f.empresa_id === null && (
            <Button size="sm" variant="outline" onClick={gerar}>Gerar código de adesão</Button>
          )}
          {f.empresa_id !== null && (
            <Button size="sm" variant="ghost" onClick={desfazer}>Desfazer vínculo</Button>
          )}
        </Inline>
      )}
      {codigo && (
        <p className="mt-2 rounded-md border border-border bg-muted p-2">
          Código: <strong className="font-mono tracking-wider">{codigo.codigo}</strong> · vale {validade} dias (até {dataBR(codigo.expira_em)}).
          Envie para quem administra a empresa da associação. Ele aparece só agora.
        </p>
      )}
      {erro && <p className="mt-2 text-destructive">{erro}</p>}

      {superadmin && f.empresa_id === null && (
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

function Aderir({ podeEditar }: { podeEditar: boolean }) {
  const form = useForm({ codigo: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/associacoes/empresas/aderir');
  };

  return (
    <Card>
      <CardHeader><CardTitle>Entrar numa rede</CardTitle></CardHeader>
      <CardContent>
        <p className="mb-3 text-sm text-muted-foreground">
          Esta empresa ainda não faz parte de uma rede. Se a rede (federação) enviou um código de adesão, digite aqui.
          Ao entrar, a rede passa a ver só números da associação e o nome de quem aceitou aparecer para a rede.
          Prontuários e dados de saúde continuam só com a associação.
        </p>
        {podeEditar ? (
          <form onSubmit={enviar}>
            <Inline gap={2}>
              <Input
                className="w-48 font-mono uppercase"
                placeholder="XXXXX-XXXXX"
                aria-label="Código de adesão"
                value={form.data.codigo}
                onChange={(e) => form.setData('codigo', e.target.value)}
              />
              <Button type="submit" disabled={form.processing}>Entrar na rede</Button>
            </Inline>
            {form.errors.codigo && <p className="mt-1 text-sm text-destructive">{form.errors.codigo}</p>}
          </form>
        ) : (
          <p className="text-sm text-muted-foreground">Peça a quem administra a associação para digitar o código.</p>
        )}
      </CardContent>
    </Card>
  );
}

export default function EmpresasDasAssociacoes({ papel, pode_editar, pode_rede, superadmin, validade_dias, rede, fichas }: Props) {
  const subtitulo = papel === 'rede'
    ? 'Cada associação tem a sua empresa; a rede vê só os números'
    : papel === 'associacao'
      ? 'Esta empresa é de uma associação da rede'
      : 'Esta empresa ainda não faz parte de uma rede';

  return (
    <AppShellV2>
      <div data-contract="cabecalho">
        <PageHeader title="Empresas das associações" subtitle={subtitulo} />
      </div>

      <div data-contract="conteudo" className="mt-6">
        {papel === 'associacao' && rede && (
          <Card>
            <CardHeader><CardTitle>Rede</CardTitle></CardHeader>
            <CardContent>
              <p className="text-sm">
                Esta associação faz parte de <strong>{rede.nome}</strong>
                {rede.vinculada_em ? ` desde ${dataBR(rede.vinculada_em)}` : ''}.
              </p>
              <p className="mt-2 text-sm text-muted-foreground">
                A rede vê os números da associação e o nome de quem aceitou aparecer para ela. Associadas, planos e prontuários são só da associação.
              </p>
            </CardContent>
          </Card>
        )}

        {papel === 'avulsa' && <Aderir podeEditar={pode_editar} />}

        {papel === 'rede' && (
          <Card>
            <CardHeader><CardTitle>Associações da rede</CardTitle></CardHeader>
            <CardContent>
              <Deferred data="fichas" fallback={<Skeleton className="h-40 w-full" />}>
                {(fichas ?? []).length === 0 ? (
                  <p className="text-sm text-muted-foreground">Nenhuma associação no seu alcance.</p>
                ) : (
                  <ul className="divide-y divide-border">
                    {(fichas ?? []).map((f) => (
                      <LinhaFicha key={f.id} f={f} podeGravar={pode_editar && pode_rede} superadmin={superadmin} validade={validade_dias} />
                    ))}
                  </ul>
                )}
              </Deferred>
            </CardContent>
          </Card>
        )}
      </div>
    </AppShellV2>
  );
}
