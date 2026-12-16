// @docvault
//   tela: /ponto/intercorrencias/show
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-001
//   rules: R-PONT-001, R-PONT-004
//   adrs: arq/0001
//   tests: Modules/PontoWr2/Tests/Feature/IntercorrenciasShowTest

import AppShellV2 from '@/Layouts/AppShellV2';
import PontoAreaHeader from '@/Pages/Ponto/_shared/PontoAreaHeader';
import { Inline } from '@/Components/layout';
import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { ArrowLeft, Check, Send, X, XCircle } from 'lucide-react';
import { toast } from 'sonner';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';

interface I {
  id: number | string;
  codigo: string;
  tipo: string;
  estado: string;
  prioridade: string;
  data: string | null;
  dia_todo: boolean;
  intervalo_inicio: string | null;
  intervalo_fim: string | null;
  justificativa: string;
  impacta_apuracao: boolean;
  descontar_banco_horas: boolean;
  motivo_rejeicao: string | null;
  tem_anexo: boolean;
  pode_baixar_anexo: boolean;
  created_at: string | null;
  updated_at: string | null;
  colaborador: { id: number | null; matricula: string | null; nome: string };
  solicitante: { nome: string };
  aprovador: { nome: string | null };
}

interface Props { intercorrencia: I; }

// Rótulo humano do estado — o enum vinha cru (RASCUNHO, PENDENTE…) no badge.
const estadoLabel: Record<string, string> = {
  RASCUNHO: 'Rascunho', PENDENTE: 'Aguardando aprovação', APROVADA: 'Aprovada',
  REJEITADA: 'Rejeitada', APLICADA: 'Aplicada', CANCELADA: 'Cancelada',
};

const estadoVariant: Record<string, 'default' | 'secondary' | 'destructive' | 'outline'> = {
  RASCUNHO: 'outline', PENDENTE: 'default', APROVADA: 'default',
  REJEITADA: 'destructive', APLICADA: 'secondary', CANCELADA: 'outline',
};

export default function IntercorrenciasShow({ intercorrencia: i }: Props) {
  // Confirmação pelo AlertDialog do DS (antes: window.confirm nativo, fora do tema e sem
  // dizer o que acontece depois). As rotas e o payload são os mesmos.
  const { pedir, dialogo } = useConfirmarAcao();

  const submeter = () => pedir({
    titulo: 'Submeter para aprovação?',
    descricao: 'A intercorrência sai do rascunho e vai para a fila de quem aprova. Depois disso ela não pode mais ser editada.',
    rotuloConfirmar: 'Submeter',
    onConfirmar: () => router.post(`/ponto/intercorrencias/${i.id}/submeter`, {}, {
      onSuccess: () => toast.success('Submetida para aprovação.'),
      onError: () => toast.error('Não foi possível submeter. Recarregue a página e tente de novo.'),
    }),
  });

  const cancelar = () => pedir({
    titulo: 'Cancelar esta intercorrência?',
    descricao: 'Ela fica registrada como cancelada e não volta a ser editável nem aprovável. Esta ação não pode ser desfeita.',
    rotuloConfirmar: 'Cancelar intercorrência',
    perigo: true,
    onConfirmar: () => router.post(`/ponto/intercorrencias/${i.id}/cancelar`, {}, {
      onSuccess: () => toast.success('Intercorrência cancelada.'),
      onError: () => toast.error('Não foi possível cancelar. Recarregue a página e tente de novo.'),
    }),
  });

  const canEdit    = i.estado === 'RASCUNHO';
  const canSubmit  = i.estado === 'RASCUNHO';
  const canCancel  = ['RASCUNHO', 'PENDENTE'].includes(i.estado);

  return (
    <>
      <Head title={`Intercorrência ${i.codigo}`} />
      <div className="mx-auto max-w-4xl p-6 space-y-4">
        {/* ADR 0182 PageHeader canon — Wave Ponto 2026-05-22 */}
        <PontoAreaHeader active="intercorrencias" />
        <Inline justify="between" align="center" gap={3}>
          <div>
            <h2 className="text-lg font-semibold">Intercorrência <span className="text-muted-foreground font-normal">· {i.codigo}</span></h2>
            <p className="text-sm text-muted-foreground flex items-center gap-2">
              <Badge variant={estadoVariant[i.estado]} className="text-[10px]">{estadoLabel[i.estado] ?? i.estado}</Badge>
              {i.prioridade === 'URGENTE' && <Badge variant="destructive" className="text-[10px]">Urgente</Badge>}
              <span>Criada em {i.created_at}</span>
            </p>
          </div>
          <Inline gap={2} align="center">
            <Button variant="outline" size="sm" asChild>
              <Link href="/ponto/intercorrencias"><ArrowLeft size={14} className="mr-1.5" /> Voltar</Link>
            </Button>
          </Inline>
        </Inline>

        {/* Estado REJEITADA: mostra motivo */}
        {i.estado === 'REJEITADA' && i.motivo_rejeicao && (
          <Alert variant="destructive">
            <XCircle size={14} />
            <AlertTitle>Rejeitada por {i.aprovador.nome ?? 'aprovador'}</AlertTitle>
            <AlertDescription>{i.motivo_rejeicao}</AlertDescription>
          </Alert>
        )}

        {i.estado === 'APROVADA' && i.aprovador.nome && (
          <Alert className="border-success/40">
            <Check size={14} className="text-success-fg" />
            <AlertTitle>Aprovada por {i.aprovador.nome}</AlertTitle>
            <AlertDescription>Aprovada em {i.updated_at}</AlertDescription>
          </Alert>
        )}

        <Card>
          <CardHeader>
            <CardTitle className="text-base">Dados</CardTitle>
          </CardHeader>
          <CardContent className="space-y-3 text-sm">
            <Row label="Colaborador">
              <strong>{i.colaborador.nome}</strong>
              {i.colaborador.matricula && <span className="ml-2 text-xs text-muted-foreground">mat. {i.colaborador.matricula}</span>}
            </Row>
            <Row label="Tipo">{i.tipo.replace(/_/g, ' ')}</Row>
            <Row label="Data">
              {i.data ?? '—'}
              {i.dia_todo && <span className="ml-2 text-xs text-muted-foreground">(dia todo)</span>}
              {!i.dia_todo && i.intervalo_inicio && (
                <span className="ml-2 text-xs text-muted-foreground">
                  {i.intervalo_inicio} – {i.intervalo_fim}
                </span>
              )}
            </Row>
            <Row label="Justificativa">
              <span className="whitespace-pre-wrap">{i.justificativa}</span>
            </Row>
            <Row label="Impacta apuração">{i.impacta_apuracao ? 'Sim' : 'Não'}</Row>
            <Row label="Desconta BH">{i.descontar_banco_horas ? 'Sim' : 'Não'}</Row>
            {/* UC-INTCRE-04: o payload traz só o FATO de haver comprovante, nunca o caminho.
                O link aparece só a quem aprova — e a rota recusa (403) quem não aprova. */}
            <Row label="Comprovante">
              {!i.tem_anexo ? '—' : i.pode_baixar_anexo ? (
                <a href={`/ponto/intercorrencias/${i.id}/anexo`} className="text-primary underline underline-offset-2">
                  Baixar comprovante
                </a>
              ) : (
                <span className="text-muted-foreground">Anexado — visível para quem aprova</span>
              )}
            </Row>
            <Row label="Solicitante">{i.solicitante.nome}</Row>
          </CardContent>
        </Card>

        {/* Ações por estado */}
        <div className="flex flex-wrap gap-2 justify-end">
          {canEdit && (
            <Button variant="outline" asChild>
              <Link href={`/ponto/intercorrencias/${i.id}/edit`}>Editar</Link>
            </Button>
          )}
          {canSubmit && (
            <Button onClick={submeter} className="gap-1.5">
              <Send size={14} aria-hidden /> Submeter para aprovação
            </Button>
          )}
          {canCancel && (
            <Button variant="destructive" onClick={cancelar} className="gap-1.5">
              <X size={14} aria-hidden /> Cancelar intercorrência
            </Button>
          )}
        </div>
      </div>
      {dialogo}
    </>
  );
}

IntercorrenciasShow.layout = (page: ReactNode) => (
  <AppShellV2 breadcrumbItems={[
    { label: 'Ponto WR2' },
    { label: 'Intercorrências', href: '/ponto/intercorrencias' },
  ]}>
    {page}
  </AppShellV2>
);

function Row({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="grid grid-cols-1 md:grid-cols-3 gap-2 py-1.5 border-b border-border last:border-0">
      <span className="text-xs text-muted-foreground">{label}</span>
      <span className="md:col-span-2">{children}</span>
    </div>
  );
}
