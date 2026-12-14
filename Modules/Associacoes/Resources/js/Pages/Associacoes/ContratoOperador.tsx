// @memcofre
//   tela: /associacoes/contrato-operador
//   module: Associacoes
//   stories: US-ASSOC-006 (termo de operador LGPD) · ADR 0463 D1 · ADR 0469
//   permissao: associacoes.access para ler · aceitar exige associacoes.editar (o superadmin em suporte não aceita)
//
// Termo de operador entre a plataforma e a associação. O texto é MINUTA (revisão jurídica pendente) e só
// repete o que as ADRs decidem. O aceite guarda quem, quando, a versão e o hash do texto; versão nova
// pede aceite de novo.
import AppShellV2 from '@/Layouts/AppShellV2';
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { trilhaAssociacao } from './_components/trilhaAssociacao';
import { ErroDaAcao } from './_components/ErroDaAcao';
import { primeiroErro } from './_components/ConfirmarAcao';

interface Situacao { versao: string; aceito: boolean; aceito_em: string | null; aceito_por: string | null; versao_aceita: string | null }
interface Props {
  associacao: { id: number; nome: string } | null;
  versao: string;
  texto: string[];
  situacao: Situacao | null;
  pode_aceitar: boolean;
}

const quandoBR = (s: string) => {
  const [d = '', h] = s.split(' ');
  return `${d.split('-').reverse().join('/')}${h ? ` às ${h}` : ''}`;
};

export default function ContratoOperador({ associacao, versao, texto, situacao, pode_aceitar }: Props) {
  const form = useForm({ versao });
  // Erro que não é da versão (sessão expirada, permissão, falha do servidor) ficava mudo: o toast
  // global só lê flash.error. Mostra no lugar do aceite, com o que fazer.
  const [erro, setErro] = useState<string | null>(null);
  const aceitar = (e: FormEvent) => {
    e.preventDefault();
    setErro(null);
    form.post('/associacoes/contrato-operador/aceite', {
      preserveScroll: true,
      onError: (erros) => { if (!erros.versao) setErro(primeiroErro(erros)); },
    });
  };
  const [aviso, ...paragrafos] = texto;
  return (
    <div data-screen-label="Associação · Termo de operador">
      <div data-contract="cabecalho">
        <PageHeader title="Termo de operador dos dados" subtitle={associacao ? associacao.nome : 'Cadastre a associação para aceitar o termo.'} />
      </div>
      <Stack gap={4} className="max-w-3xl p-3 sm:p-4">
        <Card className="p-4" data-contract="termo" role="region" aria-label={`Texto do termo, versão ${versao}`}>
          <Stack gap={3}>
            <Badge variant="warning" className="self-start">{aviso}</Badge>
            {paragrafos.map((p) => <Text key={p} size="sm">{p}</Text>)}
            <Text size="xs" tone="muted" id="termo-versao">Versão {versao}</Text>
          </Stack>
        </Card>
        {associacao && situacao && (
          <Card className="p-4" data-contract="aceite" role="region" aria-label="Aceite do termo">
            <Stack gap={3}>
              {situacao.aceito ? (
                <Text size="sm" role="status">Aceito {situacao.aceito_em ? `em ${quandoBR(situacao.aceito_em)}` : ''}{situacao.aceito_por ? ` por ${situacao.aceito_por}` : ''}.</Text>
              ) : (
                <Text size="sm">{situacao.versao_aceita ? 'O termo mudou desde o último aceite. Leia a versão nova.' : 'A associação ainda não aceitou o termo.'}</Text>
              )}
              {!situacao.aceito && pode_aceitar && (
                <form onSubmit={aceitar} aria-describedby="termo-versao">
                  <Stack gap={2}>
                    <ErroDaAcao mensagem={erro} onFechar={() => setErro(null)} />
                    <Button type="submit" className="min-h-11 w-full sm:min-h-0 sm:w-auto sm:self-start" disabled={form.processing}>{form.processing ? 'Registrando o aceite…' : 'Li e aceito em nome da associação'}</Button>
                    {form.errors.versao && <Text size="xs" tone="destructive" role="alert">{form.errors.versao}</Text>}
                  </Stack>
                </form>
              )}
              {!situacao.aceito && !pode_aceitar && <Text size="xs" tone="muted">Quem aceita é a diretoria da associação, com permissão de editar.</Text>}
            </Stack>
          </Card>
        )}
      </Stack>
    </div>
  );
}

ContratoOperador.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaAssociacao('Termo de operador')}>{page}</AppShellV2>;
