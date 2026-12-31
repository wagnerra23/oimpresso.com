/**
 * Alíquota efetiva do Simples da NFS-e e a confirmação de quem conferiu o extrato do DAS (UC-FCFG-22 e 36).
 *
 * Sem a confirmação o valor é provisório: serve para testar em homologação, e o servidor recusa a
 * produção (NfseConfiguracaoController). Mudar o número desmarca a confirmação, que era do número antigo.
 */
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';

interface Props {
  valor: string;
  confirmada: boolean;
  /** Dia em que este valor foi confirmado (dd/mm/aaaa); null = provisório ou ainda não salvo. */
  confirmadaEm: string | null;
  onChange: (valor: string, confirmada: boolean) => void;
  erroValor?: string;
  erroConfirmada?: string;
}

export default function AliquotaDoSimples({ valor, confirmada, confirmadaEm, onChange, erroValor, erroConfirmada }: Props) {
  const vazia = valor.trim() === '';
  return (
    <div>
      <label htmlFor="nfse-aliquota-sn" style={{ display: 'block', fontSize: 11, fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--fx-text-mute)', marginBottom: 6 }}>Alíquota efetiva do Simples (%)</label>
      <Input id="nfse-aliquota-sn" data-contract="fiscal-config-nfse-aliquota-sn" value={valor} onChange={(e) => onChange(e.target.value.replace(',', '.'), false)} inputMode="decimal" maxLength={5} placeholder="Ex.: 6.00" aria-describedby="nfse-aliquota-sn-ajuda" />
      <small id="nfse-aliquota-sn-ajuda" style={{ display: 'block', fontSize: 11, color: 'var(--fx-text-mute)', marginTop: 4 }}>Só para ME/EPP do Simples. Está no extrato do Simples do mês (PGDAS-D): o DAS dividido pela receita do mês. Vai na nota como percentual aproximado dos tributos.</small>
      {erroValor && <small style={{ color: 'var(--bad)', display: 'block', fontSize: 11 }}>{erroValor}</small>}
      <label htmlFor="nfse-aliquota-sn-ok" style={{ display: 'flex', alignItems: 'center', gap: 6, fontSize: 13, marginTop: 8 }}>
        <Checkbox id="nfse-aliquota-sn-ok" checked={confirmada} disabled={vazia} onCheckedChange={(v) => onChange(valor, v === true)} aria-describedby="nfse-aliquota-sn-ok-ajuda" />
        Conferi no extrato do DAS
      </label>
      <small id="nfse-aliquota-sn-ok-ajuda" style={{ display: 'block', fontSize: 11, color: 'var(--fx-text-mute)', marginTop: 4 }}>
        {!confirmada && 'Sem marcar, o valor é provisório e a produção fica bloqueada.'}
        {confirmada && (confirmadaEm ? `Confirmada em ${confirmadaEm}.` : 'A confirmação vale depois de salvar.')}
      </small>
      {erroConfirmada && <small style={{ color: 'var(--bad)', display: 'block', fontSize: 11 }}>{erroConfirmada}</small>}
    </div>
  );
}
