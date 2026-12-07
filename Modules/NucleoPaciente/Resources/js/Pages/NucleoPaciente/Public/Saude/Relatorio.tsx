// @memcofre
//   tela: /paciente/{token}/saude/relatorio
//   module: NucleoPaciente
//   stories: US-ASSOC-043 (Relatório para a consulta e meu histórico · UC-AMB-45 e 46)
//   permissao: pública (sem login) — link + PIN + teleatendimento, business assinado no token
//
// Relatório para levar à consulta: PDF de 30 ou 90 dias só com contagens (sem "melhorou"/"piorou").
// Meu histórico: PDF e FHIR, e o envio a uma clínica pelo código, pelas telas do módulo que guarda o
// histórico (hoje o Fisio, pelo contrato FonteDeSaudeDoApp). A Linha do tempo abre daqui.
import { Stack } from '@/Components/layout';
import { MolduraSaude } from './_components/MolduraSaude';
import type { DestinoDaBarra } from '../_components/Hoje';

interface Historico { origem: string; pdf: string; fhir: string; envio: string }

interface Props {
  token: string;
  /** Barra de baixo do associado (fluxo único); null para o paciente só da clínica. */
  barra?: DestinoDaBarra[] | null;
  periodos: number[];
  historicos: Historico[];
}

const botao = 'min-h-11 rounded-md border px-4 py-3 text-base font-medium text-primary';

export default function Relatorio({ token, periodos, historicos, barra }: Props) {
  const base = `/paciente/${token}/saude`;

  return (
    <MolduraSaude titulo="Relatório" token={token} barra={barra} ativo="relatorio">
      <Stack gap={3} data-testid="relatorio-consulta">
        <h2 className="text-lg font-semibold">Relatório para a consulta</h2>
        <p className="text-base text-muted-foreground">Um PDF com as contagens do seu diário: dias de crise, dor média e dias com ajuda. Sem avaliação.</p>
        {periodos.map((d) => (
          <a key={d} href={`${base}/relatorio.pdf?dias=${d}`} className={botao}>Gerar PDF dos últimos {d} dias</a>
        ))}
      </Stack>

      <Stack gap={3} data-testid="meu-historico">
        <h2 className="text-lg font-semibold">Meu histórico</h2>
        {historicos.length === 0 ? (
          <p className="text-base text-muted-foreground">Seu histórico de atendimentos aparece aqui quando uma clínica cuidar de você por este app.</p>
        ) : (
          historicos.map((h) => (
            <Stack key={h.origem} gap={2}>
              <a href={h.pdf} className={botao}>Baixar meu histórico em PDF</a>
              <a href={h.fhir} className={botao}>Baixar no padrão FHIR (para outro sistema de saúde)</a>
              <a href={h.envio} className={botao}>Enviar para uma clínica com o código dela</a>
            </Stack>
          ))
        )}
      </Stack>

      <a href={`${base}/linha`} className={botao}>Ver a linha do tempo</a>
    </MolduraSaude>
  );
}
