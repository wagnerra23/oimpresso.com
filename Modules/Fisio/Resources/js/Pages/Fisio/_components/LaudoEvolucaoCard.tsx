// Laudo de evolução na aba Documentos da ficha (UC-FLD-01..05). Protótipo:
// prototipo-ui/cowork/Wagner/prototipos/fisio/Laudo.dc.html.
// O PDF é montado no servidor só do que está assinado; aqui o profissional diz para quem vai
// (médico ou convênio). O destinatário só vai para o PDF, não para o log (UC-FLD-04).
import { useState } from 'react';
import { FileText } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function LaudoEvolucaoCard({ pacienteId }: { pacienteId: number }) {
  const [destinatario, setDestinatario] = useState('');
  const d = destinatario.trim();
  const href = `/fisio/pacientes/${pacienteId}/laudo.pdf${d ? `?destinatario=${encodeURIComponent(d)}` : ''}`;

  return (
    <div className="flex flex-col gap-3" data-contract="fisio-laudo-evolucao">
      <p className="text-sm text-muted-foreground">
        Síntese de uma página para quem encaminhou: diagnóstico e plano da avaliação, conduta, questionários e o acompanhamento em casa (dor do check-in e adesão). Sai só do que está assinado.
      </p>
      <div className="flex flex-wrap items-end gap-2">
        <div className="flex min-w-64 flex-1 flex-col gap-1.5">
          <Label htmlFor={`laudo-dest-${pacienteId}`}>Destinatário (opcional)</Label>
          <Input id={`laudo-dest-${pacienteId}`} maxLength={120} placeholder="Médico ou convênio" value={destinatario} onChange={(e) => setDestinatario(e.target.value)} />
        </div>
        <Button variant="outline" asChild>
          <a href={href} data-contract="fisio-laudo-evolucao-pdf"><FileText className="size-4" aria-hidden="true" /> Baixar PDF</a>
        </Button>
      </div>
      <p className="text-xs text-muted-foreground">Contém dados de saúde: compartilhe só com o destinatário indicado. Cada emissão fica registrada.</p>
    </div>
  );
}
