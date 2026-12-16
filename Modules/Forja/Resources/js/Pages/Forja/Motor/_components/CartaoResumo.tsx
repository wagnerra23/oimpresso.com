// Resumo da manhã (montado por regra às 6h). Uma peça só para /forja/motor e para a tela única da Jana.

import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';

export type Resumo = {
  data: string;
  texto: string;
  redigido_por: 'regra' | 'ia';
  notificado_em: string | null;
  lido_em: string | null;
  novo: boolean;
};

export default function CartaoResumo({ resumo }: { resumo: Resumo | null }) {
  return (
    <Card data-contract="resumo" className="mt-4">
      <CardHeader className="pb-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="text-base">Resumo da manhã</CardTitle>
          {resumo?.novo && <Badge variant="info">Novo</Badge>}
        </div>
      </CardHeader>
      <CardContent className="space-y-2 text-sm">
        {resumo ? (
          <>
            <p className="whitespace-pre-line">{resumo.texto}</p>
            <p className="text-xs text-muted-foreground">
              {resumo.redigido_por === 'ia'
                ? 'Texto redigido pela IA; cada número foi conferido com a conta do sistema.'
                : 'Montado pelo sistema a partir das contas de hoje.'}
            </p>
          </>
        ) : (
          <p className="text-muted-foreground">O resumo de hoje ainda não saiu. Ele é montado todo dia às 6h.</p>
        )}
      </CardContent>
    </Card>
  );
}
