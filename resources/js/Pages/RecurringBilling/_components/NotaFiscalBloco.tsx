// Bloco "Nota fiscal" da assinatura — Nova assinatura e Editar cobrança.
// Pedido [E] 2026-12-18: nota configurada assinatura por assinatura (como no Asaas), não só no plano.
// Desenho: prototipo-ui/cowork/Wagner/cobranca-recorrente-page.jsx — NovaAssinatura, seção "Nota fiscal"
// (mesma seção "Emissão fiscal" do formulário do plano: Tipo + Código de serviço LC 116).
// Grava em rb_subscriptions.metadata.nota (contrato em Modules/RecurringBilling/Services/NotaDaAssinatura.php).
// UC-RBSUB-13 (Index.casos.md).

import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { FieldError, RequiredMark } from '@/Components/ui/field-state';

export type NotaTipo = 'herdar' | 'nfse' | 'nfe' | 'none';

export interface NotaForm {
  tipo: NotaTipo;
  servico: string;
  descricao: string;
}

/** O que a assinatura gravou (metadata.nota). null = herda do plano. */
export interface NotaGravada {
  tipo: 'nfse' | 'nfe' | 'none';
  servico: string | null;
  descricao: string | null;
}

export const NOTA_VAZIA: NotaForm = { tipo: 'herdar', servico: '', descricao: '' };

const TIPO_LABEL: Record<'nfse' | 'nfe' | 'none', string> = {
  nfse: 'NFS-e (serviço)',
  nfe: 'NF-e (produto)',
  none: 'Sem nota',
};

const MESES = [
  'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
  'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
];

export function notaDeGravada(n: NotaGravada | null | undefined): NotaForm {
  if (!n) return NOTA_VAZIA;
  return { tipo: n.tipo, servico: n.servico ?? '', descricao: n.descricao ?? '' };
}

/** Payload do pedido: `{ tipo: null }` = herdar do plano (o servidor tira a chave). */
export function notaParaPayload(n: NotaForm): { tipo: string | null; servico: string | null; descricao: string | null } {
  if (n.tipo === 'herdar') return { tipo: null, servico: null, descricao: null };
  return {
    tipo: n.tipo,
    servico: n.tipo === 'nfse' ? n.servico.trim() || null : null,
    descricao: n.tipo === 'none' ? null : n.descricao.trim() || null,
  };
}

export function notaValida(n: NotaForm): boolean {
  return n.tipo !== 'nfse' || n.servico.trim() !== '';
}

/** Troca {mes} {ano} {cliente} pelo mês da próxima cobrança e o nome do cliente. */
export function renderDescricao(texto: string, dataIso: string | null, cliente: string | null): string {
  const d = dataIso ? new Date(`${dataIso}T12:00:00`) : new Date();
  const valida = !Number.isNaN(d.getTime());
  const trocas: Array<[string, string]> = [
    ['{mes}', valida ? MESES[d.getMonth()] : '{mes}'],
    ['{ano}', valida ? String(d.getFullYear()) : '{ano}'],
    ['{cliente}', cliente && cliente.trim() !== '' ? cliente : '{cliente}'],
  ];
  return trocas.reduce((acc, [marcador, valor]) => acc.split(marcador).join(valor), texto);
}

export default function NotaFiscalBloco({
  value,
  onChange,
  planoFiscal,
  dataReferencia,
  cliente,
  errors,
  idPrefix,
}: {
  value: NotaForm;
  onChange: (n: NotaForm) => void;
  /** Tipo do plano escolhido (para dizer o que "Herdar" significa). null = sem plano. */
  planoFiscal: 'nfse' | 'nfe' | 'none' | null;
  dataReferencia: string | null;
  cliente: string | null;
  errors: Record<string, string>;
  idPrefix: string;
}) {
  const set = (patch: Partial<NotaForm>) => onChange({ ...value, ...patch });
  const herdarLabel = planoFiscal
    ? `Herdar do plano (${TIPO_LABEL[planoFiscal]})`
    : 'Herdar do plano (sem plano: sem nota)';
  const mostraDescricao = value.tipo === 'nfse' || value.tipo === 'nfe';
  const previa = value.descricao.trim() !== '' ? renderDescricao(value.descricao, dataReferencia, cliente) : '';

  return (
    <section className="rounded-[9px] border border-border px-3.5 py-3" data-contract="rb-nota-fiscal">
      <div className="cw-label mb-2">Nota fiscal</div>
      <div className="grid grid-cols-1 gap-4">
        <div>
          <Label htmlFor={`${idPrefix}-nota-tipo`} className="cw-label">
            Tipo
          </Label>
          <Select value={value.tipo} onValueChange={(v) => set({ tipo: v as NotaTipo })}>
            <SelectTrigger id={`${idPrefix}-nota-tipo`} variant="cowork" className="w-full" aria-label="Tipo de nota fiscal">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="herdar">{herdarLabel}</SelectItem>
              <SelectItem value="nfse">NFS-e (serviço)</SelectItem>
              <SelectItem value="nfe">NF-e (produto)</SelectItem>
              <SelectItem value="none">Sem nota</SelectItem>
            </SelectContent>
          </Select>
          <FieldError>{errors['nota.tipo']}</FieldError>
        </div>

        {value.tipo === 'nfse' && (
          <div>
            <Label htmlFor={`${idPrefix}-nota-servico`} className="cw-label">
              Código do serviço <RequiredMark />
            </Label>
            <Input
              variant="cowork"
              id={`${idPrefix}-nota-servico`}
              className="font-mono"
              value={value.servico}
              maxLength={16}
              onChange={(e) => set({ servico: e.target.value })}
              placeholder="17.14"
            />
            <p className="mt-1 text-[11px] text-muted-foreground">Item da lista de serviços (LC 116/2003).</p>
            <FieldError>{errors['nota.servico']}</FieldError>
          </div>
        )}

        {mostraDescricao && (
          <div>
            <Label htmlFor={`${idPrefix}-nota-descricao`} className="cw-label">
              Descrição da nota <span className="font-normal text-muted-foreground">(opcional)</span>
            </Label>
            <Textarea
              id={`${idPrefix}-nota-descricao`}
              value={value.descricao}
              onChange={(e) => set({ descricao: e.target.value })}
              rows={2}
              maxLength={500}
              placeholder="Mensalidade de {mes}/{ano} — {cliente}"
            />
            <p className="mt-1 text-[11px] text-muted-foreground">
              Use {'{mes}'}, {'{ano}'} e {'{cliente}'}: trocados na emissão de cada mês.
            </p>
            {previa !== '' && (
              <p className="mt-1.5 rounded-md bg-muted px-2.5 py-1.5 text-xs text-foreground" data-testid="rb-nota-previa">
                <span className="text-muted-foreground">Prévia: </span>
                {previa}
              </p>
            )}
            <FieldError>{errors['nota.descricao']}</FieldError>
          </div>
        )}
      </div>
    </section>
  );
}
