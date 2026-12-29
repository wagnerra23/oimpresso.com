// PurchaseReturn/Registrar · bloco "Financeiro" da devolução ao fornecedor (onda 7 do roteiro
// Devolução V3.2). Espelho do EscolhaFinanceira da venda (onda 3).
//
// Decisão do Luiz (2026-12-11), "vai depender do acordado com o fornecedor":
//   - abater: a compra ainda tem parcela a pagar → nasce uma parcela a receber do fornecedor, que o
//     Financeiro agrupa com a parcela a pagar da compra (a parcela da compra não muda de valor);
//   - receber: o fornecedor devolve o dinheiro → conta a receber com forma e vencimento;
//   - crédito: o valor fica de saldo com o fornecedor e não vence ("a regra é deles").
//
// REGRA MESTRE: a tela não calcula valor. Opções, bloqueios e números (já em texto) vêm do servidor
// (FinanceiroDaDevolucaoCompra::situacao), que confere a escolha de novo ao concluir.

import { Landmark } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { SecaoDevolucao } from '@/Pages/SellReturn/_components/secao';
import { fmtDataBr, hojeLocal } from '@/Lib/datetime-br';
import type { EscolhaAcerto, OpcaoAcerto, SituacaoAcerto } from './acertoCompra';

/** O que a escolha faz, em duas linhas. `valorTexto` é o total da prévia do servidor. */
function efeito(s: SituacaoAcerto, e: EscolhaAcerto, valorTexto: string | null): [string, string] {
  const de = valorTexto ? `de ${valorTexto}` : 'do valor da devolução';
  const forma = s.formas_receber.find((f) => f.valor === e.forma)?.rotulo ?? '';
  switch (e.opcao) {
    case 'abater':
      if (s.abate_na_hora) {
        return [`Desconto ${de} no que falta pagar desta compra (${s.em_aberto_texto}).`, 'Ao concluir, fica uma conta só, com o que sobra, para pagar no Financeiro. Cancelar a devolução desfaz.'];
      }
      return [
        `Parcela a receber do fornecedor, ${de}. A parcela da compra não muda.`,
        `No Financeiro, agrupe com o que falta pagar da compra (${s.em_aberto_texto}): o que sobra é o novo valor a pagar.`,
      ];
    case 'receber':
      return [`Conta a receber ${de}, vence em ${e.vencimento ? fmtDataBr(e.vencimento) : '—'}.`, `Forma: ${forma.toLowerCase()}. A baixa é feita no Financeiro quando o dinheiro cair.`];
    case 'credito':
      return [`Crédito ${de} com o fornecedor.`, `A parcela da compra continua a pagar. O crédito aparece como adiantamento ao pagar uma próxima compra (saldo hoje: ${s.saldo_fornecedor_texto}).`];
    default:
      return ['Escolha o que fazer com o valor.', ''];
  }
}

export default function AcertoFinanceiroCompra({
  situacao: s,
  escolha,
  onChange,
  valorTexto,
}: {
  situacao: SituacaoAcerto;
  escolha: EscolhaAcerto;
  onChange: (e: EscolhaAcerto) => void;
  valorTexto: string | null;
}) {
  const mudar = (parcial: Partial<EscolhaAcerto>) => onChange({ ...escolha, ...parcial });
  const [ef1, ef2] = efeito(s, escolha, valorTexto);

  return (
    <SecaoDevolucao data-contract="acerto-financeiro" icone={<Landmark />} tom="info" titulo="Financeiro" sub="Conta a pagar da compra e o que fazer com o valor">
      <Stack gap={3} className="text-sm">
        {s.parcelas.length > 0 ? (
          <Stack gap={1} data-contract="parcelas-compra">
            <span className="text-xs text-muted-foreground">Conta a pagar da compra</span>
            {s.parcelas.map((p) => (
              <Inline key={p.titulo_id} justify="between" className={`text-xs ${p.aberto <= 0.005 ? 'text-muted-foreground line-through' : ''}`}>
                <span className="font-mono">{p.numero}</span>
                <span>{p.vencimento_texto}</span>
                <span className="font-mono">{p.aberto_texto}</span>
                <span>{p.aberto <= 0.005 ? 'paga' : 'a pagar'}</span>
              </Inline>
            ))}
          </Stack>
        ) : (
          <span className="text-xs text-muted-foreground">{s.financeiro ? 'A compra não tem conta a pagar em aberto no Financeiro.' : 'O Financeiro não está instalado nesta empresa.'}</span>
        )}

        <span className="text-[10.5px] font-semibold uppercase tracking-[.04em] text-[var(--text-dim)]">O que foi combinado com o fornecedor</span>
        <RadioGroup value={escolha.opcao ?? ''} onValueChange={(v) => mudar({ opcao: v as OpcaoAcerto })} className="gap-2" aria-label="O que fazer com o valor da devolução">
          {s.opcoes.map((o) => (
            <Inline key={o.valor} gap={2} className="items-start" data-contract={`acerto-${o.valor}`}>
              <RadioGroupItem id={`acerto-${o.valor}`} value={o.valor} disabled={o.bloqueio !== null} />
              <Label htmlFor={`acerto-${o.valor}`} className={`font-normal ${o.bloqueio ? 'text-muted-foreground' : ''}`}>
                {/* Um filho só: o Label do DS é flex e poria o título e a explicação lado a lado. */}
                <span className="text-sm">
                  {o.rotulo}
                  <span className="block text-xs text-muted-foreground">{o.bloqueio ?? o.descricao}</span>
                </span>
              </Label>
            </Inline>
          ))}
        </RadioGroup>

        {escolha.opcao === 'receber' && (
          <Inline gap={2} className="ml-6" data-contract="receber-campos">
            <Stack gap={1}>
              <Label htmlFor="acerto-vencimento" className="text-xs">
                Vencimento
              </Label>
              <Input id="acerto-vencimento" type="date" className="h-[35px]" min={hojeLocal()} value={escolha.vencimento} onChange={(ev) => mudar({ vencimento: ev.target.value })} />
            </Stack>
            <Stack gap={1}>
              <Label className="text-xs">Forma</Label>
              <Select value={escolha.forma} onValueChange={(v) => mudar({ forma: v })}>
                <SelectTrigger className="h-[35px] w-48" aria-label="Forma em que o fornecedor devolve o dinheiro">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {s.formas_receber.map((f) => (
                    <SelectItem key={f.valor} value={f.valor}>
                      {f.rotulo}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </Stack>
          </Inline>
        )}

        <div className="rounded-md border border-[var(--border)] bg-[var(--bg-2)] p-2" data-contract="acerto-efeito">
          <strong className="block">{ef1}</strong>
          {ef2 && <span className="text-xs text-muted-foreground">{ef2}</span>}
        </div>
      </Stack>
    </SecaoDevolucao>
  );
}
