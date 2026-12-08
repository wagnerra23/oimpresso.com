// Onda 3 · bloco "Financeiro" do registro de devolução de venda: as parcelas da venda, o "caixa"
// (prazo de edição da empresa) e o que fazer com o valor desta ocorrência — abater as parcelas
// (da última para a primeira; a sobra vira crédito), crédito com validade, vale-troca, parcela a
// pagar (forma e vencimento), estorno na adquirente (venda no cartão) ou cobrar normalmente (venda
// sem nota). Protótipo Devolução V3.2, `blocoFinanceiro`.
//
// REGRA MESTRE: a tela não decide valor. As opções e os bloqueios vêm do servidor
// (FinanceiroDaDevolucao::situacao) e o efeito do abatimento vem da prévia do servidor
// (DevolucaoVendaTituloService::previa). O servidor confere a escolha de novo ao concluir.

import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Badge } from '@/Components/ui/badge';
import { Inline, Stack } from '@/Components/layout';
import { fmtDataBr as fmtData } from '@/Lib/datetime-br';
import { fmtBRL } from './ocorrencia';

export type OpcaoFinanceira = 'abater' | 'credito' | 'vale' | 'parcela' | 'estorno' | 'cobrar';

export interface ParcelaDaVenda {
  titulo_id: number;
  numero: string;
  vencimento: string;
  valor: number;
  aberto: number;
  status: string;
  boleto: boolean;
  boleto_a_reemitir: { valor_boleto: number; valor_aberto: number } | null;
}

/** DevolucaoVendaController@registrar → `financeiro` (FinanceiroDaDevolucao::situacao). */
export interface SituacaoFinanceira {
  opcoes: { valor: OpcaoFinanceira; rotulo: string; descricao: string; bloqueio: string | null }[];
  padrao: OpcaoFinanceira | null;
  parcelas: ParcelaDaVenda[];
  em_aberto: number;
  prazo: { aberto: boolean; dias: number | null; ate: string | null };
  cartao_estornavel: number;
  sem_nota: boolean;
  credito: { meses: number; vence_em: string };
  formas_parcela: { valor: string; rotulo: string }[];
}

/** Parcela na prévia do servidor: o abatimento desta devolução em cada uma. */
export interface ParcelaNaPrevia {
  titulo_id: number;
  numero: string;
  vencimento: string;
  aberto: number;
  abate: number;
  depois: number;
  boleto: boolean;
}

export interface Escolha {
  opcao: OpcaoFinanceira | null;
  forma: string;
  vencimento: string;
  autorizacao: string;
}

interface Props {
  situacao: SituacaoFinanceira;
  escolha: Escolha;
  onChange: (e: Escolha) => void;
  /** Total desta ocorrência (prévia da tela; o servidor confere). */
  valor: number;
  /** Prévia do servidor: abatimento por parcela e o que sobra além do aberto. */
  previa: { parcelas: ParcelaNaPrevia[]; credito: number } | null;
  receberAgora: boolean;
}

const hojeIso = (): string => new Date().toISOString().slice(0, 10);

/** O que a escolha faz, em duas linhas (protótipo `efeitoFin`). */
function efeito(s: SituacaoFinanceira, e: Escolha, valor: number, previa: Props['previa']): [string, string] {
  const forma = s.formas_parcela.find((f) => f.valor === e.forma)?.rotulo ?? '';
  switch (e.opcao) {
    case 'cobrar':
      return ['Nada muda no contas a receber.', 'Use quando o valor do que voltou já está acertado na venda, por exemplo produto trocado ou avaria por conta do cliente.'];
    case 'credito':
      return [`Crédito de ${fmtBRL(valor)} para o cliente.`, `Aparece no caixa na próxima venda. Vence em ${fmtData(s.credito.vence_em)} (${s.credito.meses} meses).`];
    case 'vale':
      return [`Vale-troca de ${fmtBRL(valor)} no saldo do cliente.`, 'Aparece no caixa como Adiantamento e não vence.'];
    case 'estorno':
      return [`Estorno de ${fmtBRL(valor)} na adquirente.`, `Pago no cartão nesta venda e ainda não estornado: ${fmtBRL(s.cartao_estornavel)}. Faça o estorno na maquininha ou no portal antes de concluir.`];
    case 'parcela':
      return [
        `Conta a pagar nova: ${fmtBRL(valor)}, vence em ${e.vencimento ? fmtData(e.vencimento) : '—'}.`,
        `${s.prazo.aberto ? '' : 'O caixa da venda continua fechado; a devolução entra no Financeiro de hoje. '}Forma: ${forma.toLowerCase()}.`,
      ];
    case 'abater': {
      if (!previa) return ['Abate das parcelas em aberto.', 'Calculando o efeito…'];
      const mexidas = previa.parcelas.filter((p) => p.abate > 0.005);
      const linhas = mexidas.map((p) => `Parcela ${p.numero}: ${fmtBRL(p.aberto)} → ${fmtBRL(p.depois)}`).join(' · ');
      const sobra = Math.min(valor, previa.credito);
      const boletos = mexidas.some((p) => p.boleto);
      return [
        linhas || 'Nada a abater agora.',
        sobra > 0.005
          ? `Sobram ${fmtBRL(sobra)} além do que está em aberto: viram crédito do cliente, válido até ${fmtData(s.credito.vence_em)}.`
          : boletos
            ? 'O boleto das parcelas alteradas fica marcado para reemitir na gaveta.'
            : 'As parcelas ficam com o valor novo no Financeiro.',
      ];
    }
    default:
      return ['Escolha o que fazer com o valor.', ''];
  }
}

export function EscolhaFinanceira({ situacao: s, escolha, onChange, valor, previa, receberAgora }: Props) {
  const mudar = (parcial: Partial<Escolha>) => onChange({ ...escolha, ...parcial });
  const pagas = s.parcelas.filter((p) => p.aberto <= 0.005).length;
  const situacaoTitulo = s.parcelas.length === 0 ? null : pagas === s.parcelas.length ? 'Pago' : pagas > 0 ? 'Parcial' : 'Em aberto';
  const [ef1, ef2] = efeito(s, escolha, valor, previa);

  return (
    <Stack gap={3} className="text-sm" data-contract="escolha-financeira">
      {s.parcelas.length > 0 ? (
        <Stack gap={1} data-contract="parcelas">
          <Inline justify="between" className="items-center">
            <span className="text-xs text-muted-foreground">Conta a receber da venda</span>
            <Inline gap={1}>
              {situacaoTitulo && <Badge variant={situacaoTitulo === 'Pago' ? 'success' : 'warning'}>{situacaoTitulo}</Badge>}
              <Badge variant={s.prazo.aberto ? 'success' : 'danger'} data-contract="caixa">
                {s.prazo.aberto ? 'Caixa aberto' : `Caixa fechado ${s.prazo.ate ? fmtData(s.prazo.ate) : ''}`}
              </Badge>
            </Inline>
          </Inline>
          {s.parcelas.map((p) => (
            <Inline key={p.titulo_id} justify="between" className={`text-xs ${p.aberto <= 0.005 ? 'text-muted-foreground line-through' : ''}`}>
              <span className="font-mono">{p.numero}</span>
              <span>{fmtData(p.vencimento)}</span>
              <span className="font-mono">{fmtBRL(p.aberto)}</span>
              <span>{p.aberto <= 0.005 ? 'paga' : 'em aberto'}</span>
            </Inline>
          ))}
        </Stack>
      ) : (
        <span className="text-xs text-muted-foreground">A venda não tem conta a receber no Financeiro.</span>
      )}

      <span className="text-[10.5px] font-semibold uppercase tracking-[.04em] text-[var(--text-dim)]">O que fazer com {fmtBRL(valor)}</span>
      <RadioGroup value={escolha.opcao ?? ''} onValueChange={(v) => mudar({ opcao: v as OpcaoFinanceira })} className="gap-2" aria-label="O que fazer com o valor da devolução">
        {s.opcoes.map((o) => (
          <Inline key={o.valor} gap={2} className="items-start" data-contract={`opcao-${o.valor}`}>
            <RadioGroupItem id={`fin-${o.valor}`} value={o.valor} disabled={o.bloqueio !== null} />
            <Label htmlFor={`fin-${o.valor}`} className={`font-normal ${o.bloqueio ? 'text-muted-foreground' : ''}`}>
              {o.rotulo}
              <span className="block text-xs text-muted-foreground">{o.bloqueio ?? o.descricao}</span>
            </Label>
          </Inline>
        ))}
      </RadioGroup>

      {escolha.opcao === 'parcela' && (
        <Inline gap={2} className="ml-6" data-contract="parcela-campos">
          <Stack gap={1}>
            <Label htmlFor="fin-vencimento" className="text-xs">
              Vencimento
            </Label>
            <Input id="fin-vencimento" type="date" className="h-[35px]" min={hojeIso()} value={escolha.vencimento} onChange={(ev) => mudar({ vencimento: ev.target.value })} />
          </Stack>
          <Stack gap={1}>
            <Label className="text-xs">Forma</Label>
            <Select value={escolha.forma} onValueChange={(v) => mudar({ forma: v })}>
              <SelectTrigger className="h-[35px] w-48" aria-label="Forma de pagamento da parcela">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {s.formas_parcela.map((f) => (
                  <SelectItem key={f.valor} value={f.valor}>
                    {f.rotulo}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </Stack>
        </Inline>
      )}

      {escolha.opcao === 'estorno' && (
        <Stack gap={1} className="ml-6" data-contract="estorno-campos">
          <Label htmlFor="fin-autorizacao" className="text-xs">
            Código da autorização do estorno
          </Label>
          <Input id="fin-autorizacao" className="h-[35px] w-56" maxLength={60} value={escolha.autorizacao} onChange={(ev) => mudar({ autorizacao: ev.target.value })} />
        </Stack>
      )}

      <div className="rounded-md border border-[var(--border)] bg-[var(--bg-2)] p-2" data-contract="efeito">
        <strong className="block">{ef1}</strong>
        {ef2 && <span className="text-xs text-muted-foreground">{ef2}</span>}
        {!receberAgora && <span className="block text-xs text-muted-foreground">Sem a mercadoria, nada muda no Financeiro agora: a escolha vale quando ela for recebida.</span>}
      </div>
    </Stack>
  );
}

/** A escolha está completa para enviar? (Parcela pede vencimento; estorno pede autorização.) */
export function escolhaCompleta(e: Escolha): boolean {
  if (!e.opcao) return false;
  if (e.opcao === 'parcela') return /^\d{4}-\d{2}-\d{2}$/.test(e.vencimento) && e.forma !== '';
  if (e.opcao === 'estorno') return e.autorizacao.trim() !== '';
  return true;
}

/** Escolha inicial: a primeira opção liberada pelo servidor, vencimento em 7 dias. */
export function escolhaInicial(s: SituacaoFinanceira): Escolha {
  const em7 = new Date();
  em7.setDate(em7.getDate() + 7);
  return { opcao: s.padrao, forma: s.sem_nota ? 'acerto' : 'pix', vencimento: em7.toISOString().slice(0, 10), autorizacao: '' };
}
