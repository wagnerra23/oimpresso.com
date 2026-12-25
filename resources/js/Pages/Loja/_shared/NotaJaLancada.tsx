// O número desta nota já está em outra compra do fornecedor (XML, foto ou digitada): só grava se a pessoa confirmar (UC-VLOJ-534).
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';

export default function NotaJaLancada({ motivo, ocupado, onConfirmar }: { motivo: string; ocupado: boolean; onConfirmar: () => void }) {
  return (
    <Inline wrap justify="between" gap={3} role="alert" className="rounded-md border border-warning/40 bg-warning-soft p-3 text-sm text-warning-fg">
      <span>{motivo} Nada foi gravado. Se for outra nota com o mesmo número, confirme.</span>
      <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={onConfirmar}>É outra nota: lançar mesmo assim</Button>
    </Inline>
  );
}
