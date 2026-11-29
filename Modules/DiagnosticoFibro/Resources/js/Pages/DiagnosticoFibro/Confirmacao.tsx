// @memcofre
//   tela: /diagnostico-fibro/avaliacoes/{id}/confirmacao
//   module: DiagnosticoFibro
//   stories: US-DFIB-012 (assinatura do médico; nada sai antes) · US-DFIB-009 (conta inteira) · US-DFIB-010 (confirmação item a item) · US-DFIB-011 (diferenciais) · US-DFIB-013 (registro auditável) · US-DFIB-005 (médico com CRM ativo; encerrar sem usar)
//   permissao: dfib.access (rota) + médico com CRM ativo declarado na empresa (DfibMedico)
//
// Moldura da tela (T0, fora do dispositivo): shell, faixa do modo pesquisa, o registro já feito e o
// encerramento sem uso do cálculo (direito de não usar, ADR 0458 D12).
// Os controles de confirmação, a conta e a conclusão moram no componente regulado (ADR 0458 D3).
import AppShellV2 from '@/Layouts/AppShellV2';
import { router, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Alert, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Textarea } from '@/Components/ui/textarea';
import { FormSection } from '@/Components/ui/form-section';
import ConfirmacaoItens, { type Conta, type ContaInteira } from '../../Regulado/ConfirmacaoItens';

interface Registro {
  decisao: 'concorda' | 'discorda';
  motivo: string | null;
  // US-DFIB-011: `rotulos` é a lista vigente no registro (ausente em registros anteriores a ela).
  diferenciais: { considerados: Record<string, string>; rotulos?: Record<string, string>; outros: string | null };
  saida_nucleo: Conta;
  versao_nucleo: string;
  modo: string;
  created_at: string;
}
// US-DFIB-012: assinatura do médico; só depois dela o resultado vai ao prontuário (nunca ao paciente).
interface Assinatura {
  medico_nome: string;
  crm_numero: string;
  crm_uf: string;
  prontuario_entregue: boolean;
  prontuario_motivo: string | null;
  created_at: string;
}
interface Props {
  avaliacao: { id: number; criada_em: string | null };
  itens_paciente: Record<string, number | null>;
  faixa: string | null;
  frase_apoio: string;
  versao: string;
  diferenciais: { chave: string; rotulo: string }[];
  conta: ContaInteira | null;
  registro: Registro | null;
  encerramento: { motivo: string | null; created_at: string } | null;
  assinatura: Assinatura | null;
}

export default function Confirmacao({ avaliacao, itens_paciente, faixa, frase_apoio, versao, diferenciais, conta, registro, encerramento, assinatura }: Props) {
  const { errors } = usePage().props as { errors?: Record<string, string | undefined> };
  const rotulo = (k: string) => diferenciais.find((d) => d.chave === k)?.rotulo ?? k;
  const [motivoEnc, setMotivoEnc] = useState('');
  const [confirmo, setConfirmo] = useState(false);
  const assinar = () => router.post(`/diagnostico-fibro/avaliacoes/${avaliacao.id}/assinatura`, { confirmo }, { preserveScroll: true });
  const encerrar = () => router.post(`/diagnostico-fibro/avaliacoes/${avaliacao.id}/encerrar`, { motivo: motivoEnc }, { preserveScroll: true });

  return (
    <div className="flex flex-col gap-4 p-4">
      {faixa && <Alert variant="destructive" data-dfib-faixa><AlertTitle className="text-center tracking-wide">{faixa}</AlertTitle></Alert>}
      <PageHeader title="Confirmação dos itens" subtitle={`Avaliação ${avaliacao.id} · ${frase_apoio}`} />
      {encerramento ? (
        <FormSection title="Avaliação encerrada sem usar o cálculo" data-dfib-encerramento>
          <p className="text-sm">Encerrada em {new Date(encerramento.created_at).toLocaleString('pt-BR')}{encerramento.motivo ? ` — ${encerramento.motivo}` : ''}. O atendimento segue normalmente.</p>
        </FormSection>
      ) : registro ? (
        <FormSection title="Conclusão registrada" data-dfib-registro>
          <ul className="grid gap-1 text-sm">
            <li>Decisão do médico: <strong>{registro.decisao === 'concorda' ? 'concorda com a verificação' : 'discorda da verificação'}</strong>{registro.motivo ? ` — ${registro.motivo}` : ''}</li>
            <li>Verificação dos critérios ACR 2016 pelo núcleo: {registro.saida_nucleo.criterios_acr2016_atendidos ? 'atendidos' : 'não atendidos'} (WPI {registro.saida_nucleo.wpi}, SSS {registro.saida_nucleo.sss}) · versão {registro.versao_nucleo}</li>
            <li data-dfib-diferenciais>Diferenciais considerados: {Object.entries(registro.diferenciais.considerados).map(([k, c]) => `${registro.diferenciais.rotulos?.[k] ?? rotulo(k)} ${c === 'excluido' ? 'excluído' : 'não excluído'}`).join('; ')}{registro.diferenciais.outros ? `; outros: ${registro.diferenciais.outros}` : ''}</li>
            <li>Modo: {registro.modo} · registrado em {new Date(registro.created_at).toLocaleString('pt-BR')}</li>
          </ul>
          {assinatura ? (
            <p className="text-sm" data-dfib-assinatura>
              Assinada por <strong>{assinatura.medico_nome}</strong> (CRM {assinatura.crm_numero}/{assinatura.crm_uf}) em {new Date(assinatura.created_at).toLocaleString('pt-BR')}.{' '}
              {assinatura.prontuario_entregue ? 'Enviada ao prontuário.' : 'Não enviada ao prontuário (nenhum prontuário ligado ou avaliação sem paciente).'} O paciente não recebe o resultado do cálculo.
            </p>
          ) : (
            <div className="grid gap-2" data-dfib-assinar>
              <p className="text-sm">Nada sai deste módulo antes da sua assinatura, e a assinatura não se desfaz. O paciente não recebe o resultado do cálculo.</p>
              <div className="flex items-center gap-2">
                <Checkbox id="dfib-confirmo" checked={confirmo} onCheckedChange={(c) => setConfirmo(c === true)} />
                <label htmlFor="dfib-confirmo" className="text-sm">A decisão é minha; o cálculo foi apoio à verificação dos critérios.</label>
              </div>
              {(errors?.assinatura || errors?.confirmo) && <p role="alert" className="text-sm text-destructive">{errors.assinatura ?? errors.confirmo}</p>}
              <Button type="button" onClick={assinar}>Assinar e enviar ao prontuário</Button>
            </div>
          )}
        </FormSection>
      ) : (
        <ConfirmacaoItens avaliacaoId={avaliacao.id} itensPaciente={itens_paciente} diferenciais={diferenciais} conta={conta}
          versao={versao} fraseApoio={frase_apoio} erros={errors ?? {}} />
      )}
      {!registro && !encerramento && errors?.outros && <p role="alert" className="text-sm text-destructive">{errors.outros}</p>}
      {!registro && !encerramento && (
        <FormSection title="Não usar o cálculo nesta avaliação" data-dfib-encerrar>
          <label htmlFor="dfib-motivo-encerrar" className="text-sm">Motivo (opcional)</label>
          <Textarea id="dfib-motivo-encerrar" value={motivoEnc} onChange={(e) => setMotivoEnc(e.target.value)} />
          {errors?.encerramento && <p role="alert" className="text-sm text-destructive">{errors.encerramento}</p>}
          <Button type="button" variant="outline" onClick={encerrar}>Encerrar sem usar o cálculo</Button>
        </FormSection>
      )}
    </div>
  );
}

Confirmacao.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
