// Bloco "Nota fiscal" da assinatura — Nova assinatura e Editar cobrança.
// Pedido [E] 2026-12-18: nota configurada assinatura por assinatura (como no Asaas), não só no plano.
// Desenho: prototipo-ui/cowork/Wagner/cobranca-recorrente-page.jsx — NovaAssinatura, seção "Nota fiscal"
// (mesma seção "Emissão fiscal" do formulário do plano: Tipo + Código de serviço LC 116).
// Grava em rb_subscriptions.metadata.nota (contrato em Modules/RecurringBilling/Services/NotaDaAssinatura.php).
// UC-RBSUB-13 (Index.casos.md).

import { Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { FieldError, RequiredMark } from '@/Components/ui/field-state';
import { TIPO_LABEL, renderDescricao, type NotaForm, type NotaTipo } from './notaFiscal';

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
      <Stack gap={4}>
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
      </Stack>
    </section>
  );
}
