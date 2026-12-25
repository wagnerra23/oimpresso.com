// Canal de e-mail: o endereço que a pessoa cola no serviço de e-mail para a caixa cair aqui (US-WA-335).
import { Copy, Mail } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Inline, Stack } from '@/Components/layout';

export default function EntradaDeEmailCard({ email, endereco }: { email: string | null; endereco: string }) {
  async function copiar() {
    try {
      await navigator.clipboard.writeText(endereco);
      toast.success('Endereço copiado.');
    } catch {
      toast.error('Não deu para copiar. Selecione o endereço e copie.');
    }
  }

  return (
    <Card className="p-4" data-testid="channel-entrada-email">
      <Stack gap={2}>
        <Inline gap={2} align="center"><Mail size={16} className="text-muted-foreground" aria-hidden /><h3 className="font-semibold text-sm">Receber os e-mails</h3></Inline>
        <p className="text-xs text-muted-foreground">
          No serviço de e-mail, crie uma regra que encaminhe {email ?? 'a caixa do atendimento'} para o endereço abaixo. A partir daí, cada e-mail vira uma conversa.
        </p>
        <Inline gap={2} align="center">
          <Input readOnly value={endereco} aria-label="Endereço de entrada" onFocus={(e) => e.target.select()} className="min-w-0 flex-1 text-xs" />
          <Button size="sm" variant="outline" onClick={copiar}><Copy size={14} aria-hidden /> Copiar</Button>
        </Inline>
      </Stack>
    </Card>
  );
}
