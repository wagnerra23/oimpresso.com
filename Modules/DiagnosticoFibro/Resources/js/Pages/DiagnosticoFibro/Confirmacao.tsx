// @memcofre
//   tela: /diagnostico-fibro/avaliacoes/{id}/confirmacao
//   module: DiagnosticoFibro
//   stories: US-DFIB-010 (confirmação item a item) · US-DFIB-013 (registro auditável)
//   permissao: dfib.access (rota) + dfib.confirmar (médico, provisório até a US-DFIB-005)
//
// Moldura da tela (T0, fora do dispositivo): shell, faixa do modo pesquisa e o registro já feito.
// Os controles de confirmação, a conta e a conclusão moram no componente regulado (ADR 0458 D3).
import AppShellV2 from '@/Layouts/AppShellV2';
import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Alert, AlertTitle } from '@/Components/ui/alert';
import { FormSection } from '@/Components/ui/form-section';
import ConfirmacaoItens, { type Conta } from '../../Regulado/ConfirmacaoItens';

interface Registro {
  decisao: 'concorda' | 'discorda';
  motivo: string | null;
  diferenciais: { considerados: Record<string, string>; outros: string | null };
  saida_nucleo: Conta;
  versao_nucleo: string;
  modo: string;
  created_at: string;
}
interface Props {
  avaliacao: { id: number; criada_em: string | null };
  itens_paciente: Record<string, number | null>;
  faixa: string | null;
  frase_apoio: string;
  versao: string;
  diferenciais: { chave: string; rotulo: string }[];
  conta: Conta | null;
  registro: Registro | null;
}

export default function Confirmacao({ avaliacao, itens_paciente, faixa, frase_apoio, versao, diferenciais, conta, registro }: Props) {
  const { errors } = usePage().props as { errors?: Record<string, string | undefined> };
  const rotulo = (k: string) => diferenciais.find((d) => d.chave === k)?.rotulo ?? k;

  return (
    <div className="flex flex-col gap-4 p-4">
      {faixa && <Alert variant="destructive" data-dfib-faixa><AlertTitle className="text-center tracking-wide">{faixa}</AlertTitle></Alert>}
      <PageHeader title="Confirmação dos itens" subtitle={`Avaliação ${avaliacao.id} · ${frase_apoio}`} />
      {registro ? (
        <FormSection title="Conclusão registrada" data-dfib-registro>
          <ul className="grid gap-1 text-sm">
            <li>Decisão do médico: <strong>{registro.decisao === 'concorda' ? 'concorda com a verificação' : 'discorda da verificação'}</strong>{registro.motivo ? ` — ${registro.motivo}` : ''}</li>
            <li>Verificação dos critérios ACR 2016 pelo núcleo: {registro.saida_nucleo.criterios_acr2016_atendidos ? 'atendidos' : 'não atendidos'} (WPI {registro.saida_nucleo.wpi}, SSS {registro.saida_nucleo.sss}) · versão {registro.versao_nucleo}</li>
            <li>Diferenciais: {Object.entries(registro.diferenciais.considerados).map(([k, c]) => `${rotulo(k)} ${c === 'excluido' ? 'excluído' : 'não excluído'}`).join('; ')}{registro.diferenciais.outros ? `; outros: ${registro.diferenciais.outros}` : ''}</li>
            <li>Modo: {registro.modo} · registrado em {new Date(registro.created_at).toLocaleString('pt-BR')}</li>
          </ul>
        </FormSection>
      ) : (
        <ConfirmacaoItens avaliacaoId={avaliacao.id} itensPaciente={itens_paciente} diferenciais={diferenciais} conta={conta}
          versao={versao} fraseApoio={frase_apoio} erros={errors ?? {}} />
      )}
    </div>
  );
}

Confirmacao.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
