// Relatório mensal do motor (ADR 0496 item 5): casos tratados × grupo de controle.
//
// Componente isolado: recebe o relatório já montado por regra no servidor
// (RelatorioMensal::paraTela) e só mostra. Nenhum número é calculado aqui.
// Quando um dos grupos tem menos de 10 casos medidos, a linha diz "amostra pequena"
// e não mostra ganho atribuível — a tela nunca afirma efeito sem amostra.

import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';

export type LinhaRelatorio = {
  acao: string;
  rotulo: string;
  natureza: 'recebido' | 'estimado';
  tratados: number;
  controle: number;
  taxa_tratado: number | null;
  taxa_controle: number | null;
  uplift_por_caso: number | null;
  atribuivel: number | null;
  amostra_pequena: boolean;
};

export type RelatorioMensalDados = {
  mes: string; // AAAA-MM
  texto: string;
  linhas: LinhaRelatorio[];
  total_atribuivel: number | null; // só dinheiro recebido
  total_estimado: number | null;
};

const MESES = [
  'janeiro',
  'fevereiro',
  'março',
  'abril',
  'maio',
  'junho',
  'julho',
  'agosto',
  'setembro',
  'outubro',
  'novembro',
  'dezembro',
];

const brl = (v: number | null | undefined) =>
  v == null ? '—' : v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

const pct = (v: number | null | undefined) => (v == null ? '—' : `${Math.round(v * 100)}%`);

function nomeMes(mes: string): string {
  const [ano, m] = mes.split('-').map(Number);
  return MESES[(m ?? 1) - 1] ? `${MESES[(m ?? 1) - 1]} de ${ano}` : mes;
}

export default function RelatorioMensal({ relatorio }: { relatorio: RelatorioMensalDados | null }) {
  if (relatorio == null) {
    return (
      <Card data-contract="relatorio-mensal" className="mt-6">
        <CardHeader className="pb-2">
          <CardTitle className="text-base">Relatório do mês</CardTitle>
        </CardHeader>
        <CardContent className="text-sm text-muted-foreground">
          O primeiro relatório sai no dia 1 do mês que vem, comparando o que o motor tratou com o grupo de controle.
        </CardContent>
      </Card>
    );
  }

  return (
    <Card data-contract="relatorio-mensal" className="mt-6">
      <CardHeader className="pb-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="text-base">Relatório de {nomeMes(relatorio.mes)}</CardTitle>
          <div className="flex flex-wrap gap-2">
            <Badge variant={relatorio.total_atribuivel == null ? 'neutral' : 'info'}>
              {relatorio.total_atribuivel == null
                ? 'Recebido ainda sem amostra'
                : `Recebido pelo motor: ${brl(relatorio.total_atribuivel)}`}
            </Badge>
            {relatorio.total_estimado != null && (
              <Badge variant="neutral">Valor estimado: {brl(relatorio.total_estimado)}</Badge>
            )}
          </div>
        </div>
      </CardHeader>
      <CardContent className="space-y-3 text-sm">
        {relatorio.linhas.length === 0 ? (
          <p className="text-muted-foreground">Ainda não há caso medido para comparar neste mês.</p>
        ) : (
          <div className="overflow-x-auto">
            <table data-testid="motor-relatorio-tabela" className="w-full text-left text-xs">
              <thead className="text-muted-foreground">
                <tr>
                  <th className="py-1 pr-2 font-normal">Ação</th>
                  <th className="py-1 pr-2 text-right font-normal">Do motor</th>
                  <th className="py-1 pr-2 text-right font-normal">Controle</th>
                  <th className="py-1 pr-2 text-right font-normal">Deu certo (motor × controle)</th>
                  <th className="py-1 pr-2 text-right font-normal">Ganho por caso</th>
                  <th className="py-1 text-right font-normal">Atribuível</th>
                </tr>
              </thead>
              <tbody>
                {relatorio.linhas.map((l) => (
                  <tr key={l.acao} data-testid={`motor-relatorio-${l.acao}`} className="border-t">
                    <td className="py-1 pr-2">
                      {l.rotulo}
                      {l.natureza === 'estimado' && <span className="text-muted-foreground"> (valor estimado)</span>}
                    </td>
                    <td className="py-1 pr-2 text-right">{l.tratados}</td>
                    <td className="py-1 pr-2 text-right">{l.controle}</td>
                    <td className="py-1 pr-2 text-right">
                      {pct(l.taxa_tratado)} × {pct(l.taxa_controle)}
                    </td>
                    <td className="py-1 pr-2 text-right">
                      {l.amostra_pequena ? <Badge variant="neutral">Amostra pequena</Badge> : brl(l.uplift_por_caso)}
                    </td>
                    <td className="py-1 text-right font-medium">{l.amostra_pequena ? '—' : brl(l.atribuivel)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <details className="text-xs text-muted-foreground">
          <summary className="cursor-pointer">Como ler</summary>
          <p className="mt-1 whitespace-pre-line">{relatorio.texto}</p>
          <p className="mt-1">
            Ganho só é afirmado quando os dois grupos têm ao menos 10 casos medidos no mês.
          </p>
        </details>
      </CardContent>
    </Card>
  );
}
