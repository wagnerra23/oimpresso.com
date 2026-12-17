// Ajustes › Registro (UC-JUNICA-58): o que foi aprovado nos últimos 30 dias, só leitura.
// Âncora: prototipo-ui/cowork/Wagner/jana-tela-unica.html, `ajustes()`, seção `reg`.
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';

export type ItemDoRegistro = {
  id: number;
  quando: string;
  tipo: string;
  oque: string;
  quem: string;
  onde: string;
  desfeita: boolean;
};

const HORA = new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });

export function quandoFoi(iso: string): string {
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? '' : HORA.format(d).replace(',', ' às');
}

export default function RegistroDaJana({ itens }: { itens: ItemDoRegistro[] }) {
  const resumo = itens.length === 0 ? 'Nada aprovado nos últimos 30 dias' : itens.length === 1 ? '1 aprovação nos últimos 30 dias' : `${itens.length} aprovações nos últimos 30 dias`;
  return (
    <Card className="mt-4" data-contract="jana-registro">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Registro</CardTitle>
        <p className="text-xs text-muted-foreground">{resumo}</p>
      </CardHeader>
      <CardContent>
        <p className="mb-2 text-xs text-muted-foreground">Cada sim fica guardado aqui, com quem deu e por onde. Nada se apaga.</p>
        {itens.length > 0 && (
          <ul aria-label="O que foi aprovado" className="divide-y divide-border text-sm">
            {itens.map((i) => (
              <li key={i.id} className="py-2">
                <strong className="block font-medium">{i.tipo}</strong>
                {i.oque && <span className="block text-muted-foreground">{i.oque}</span>}
                <small className="block text-xs text-muted-foreground">
                  {`${i.quem} aprovou ${i.onde} · ${quandoFoi(i.quando)}`}
                  {i.desfeita && ' · Desfeita'}
                </small>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}
