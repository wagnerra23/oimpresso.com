// VaziosDaGestao — as telas vazias e de erro da gestão da associação (US-ASSOC-029 · canvas
// AssocVazios). Regra do canvas: sempre dizer POR QUE está vazio e QUAL é o próximo passo.
// Uma peça por situação, reusada em Painel, Associadas, Mensalidades, Assembleias, Documentos,
// Lembretes e no portal (o portal usa o texto, no visual dele).
import type { ReactNode } from 'react';
import { AlertTriangle, Users } from 'lucide-react';
import EmptyState from '@/Components/shared/EmptyState';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';

/** Primeira vez: nada cadastrado ainda. Diz o que fazer e traz o botão do próximo passo. */
export function VazioPrimeiraVez({ icone, titulo, descricao, acao }: { icone: string; titulo: string; descricao: string; acao?: ReactNode }) {
  return (
    <div data-contract="vazio-primeira-vez">
      <EmptyState icon={icone} title={titulo} description={descricao} action={acao} />
    </div>
  );
}

/** Busca ou filtro sem resultado: diz o que conferir e limpa o filtro. */
export function VazioSemResultado({ titulo, descricao, onLimpar, rotulo = 'Limpar busca' }: { titulo: string; descricao: string; onLimpar: () => void; rotulo?: string }) {
  return (
    <div data-contract="vazio-sem-resultado">
      <EmptyState variant="search" icon="search-x" title={titulo} description={descricao} action={<Button variant="ghost" size="sm" onClick={onLimpar}>{rotulo}</Button>} />
    </div>
  );
}

/** Sem permissão: a área é da diretoria; diz a quem pedir. */
export function VazioSemPermissao({ descricao = 'Peça à presidente para liberar o acesso em Configurações › Usuários.' }: { descricao?: string }) {
  return (
    <div data-contract="vazio-sem-permissao">
      <EmptyState icon="lock" title="Esta área é da diretoria" description={descricao} />
    </div>
  );
}

/** Sem conta bancária no Financeiro: a mensalidade sai como título, sem boleto nem PIX, e sem onde dar baixa. */
export function AvisoSemContaBancaria({ podeEditar }: { podeEditar: boolean }) {
  return (
    <Alert className="border-warning/50" data-contract="aviso-sem-conta">
      <AlertTriangle className="text-warning-fg" />
      <AlertTitle>Sem conta bancária no Financeiro</AlertTitle>
      <AlertDescription>
        <p>As mensalidades saem como título, mas sem boleto nem PIX, e o “Marcar como pago” não tem onde registrar o recebimento. Cadastre a conta da associação para a 2ª via funcionar.</p>
        {podeEditar && <Button size="sm" asChild className="mt-1"><a href="/financeiro/contas-bancarias">Cadastrar conta</a></Button>}
      </AlertDescription>
    </Alert>
  );
}

/** Quórum da 1ª chamada não atingido: a 2ª chamada vale com qualquer número e a ata registra as duas. */
export function AvisoSemQuorum({ presentes, minimo }: { presentes: number; minimo: number }) {
  return (
    <Alert variant="destructive" data-contract="aviso-sem-quorum">
      <Users />
      <AlertTitle>Quórum não atingido na 1ª chamada</AlertTitle>
      <AlertDescription>
        <p>{presentes} de {minimo} presentes. A 2ª chamada, meia hora depois, vale com qualquer número de presentes; a ata registra as duas.</p>
      </AlertDescription>
    </Alert>
  );
}
