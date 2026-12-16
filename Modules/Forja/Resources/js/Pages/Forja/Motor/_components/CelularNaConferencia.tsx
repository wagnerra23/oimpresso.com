// Celular do cliente digitado na própria linha "Cliente sem celular" da conferência das cobranças
// (UC-MOTOR-391). Grava em contacts.mobile pelo POST /forja/motor/conferencia/{titulo}/celular; o
// servidor confere o número e a empresa, e o título sai da lista na volta (a regra é recalculada).
//
// Aqui só a ajuda de digitação: máscara do PhoneInput e o aviso de que faltam dígitos antes de enviar.
// A regra de verdade (celular brasileiro com DDD, nono dígito, cliente desta empresa) é do servidor.

import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { PhoneInput } from '@/Components/ui/phone-input';

type Props = {
  tituloId: number;
  cliente: string;
};

export default function CelularNaConferencia({ tituloId, cliente }: Props) {
  const [digitos, setDigitos] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  const campo = `celular-titulo-${tituloId}`;

  const salvar = () => {
    if (digitos.length < 10 || digitos.length > 11) {
      setErro('Digite o celular com DDD, por exemplo (48) 99999-1234.');
      return;
    }
    setErro(null);
    setEnviando(true);
    router.post(
      `/forja/motor/conferencia/${tituloId}/celular`,
      { celular: digitos },
      {
        preserveScroll: true,
        onError: (errors: Record<string, string>) => setErro(errors.celular ?? 'Não deu para salvar o celular. Tente de novo.'),
        onFinish: () => setEnviando(false),
      },
    );
  };

  return (
    <Stack gap={1} data-contract="celular-inline">
      <Label htmlFor={campo}>Celular de {cliente}</Label>
      <Inline gap={2} wrap>
        <PhoneInput
          id={campo}
          className="max-w-xs"
          value={digitos}
          placeholder="(48) 9 9999-1234"
          aria-invalid={erro !== null}
          aria-describedby={erro ? `${campo}-erro` : undefined}
          onValueChange={({ digits }) => {
            setDigitos(digits.slice(0, 11));
            setErro(null);
          }}
          onKeyDown={(e) => {
            if (e.key === 'Enter') {
              e.preventDefault();
              salvar();
            }
          }}
        />
        <Button size="sm" disabled={enviando} onClick={salvar}>
          {enviando ? 'Salvando…' : 'Salvar celular'}
        </Button>
      </Inline>
      {erro ? (
        <p id={`${campo}-erro`} role="alert" className="text-xs text-destructive">
          {erro}
        </p>
      ) : (
        <p className="text-xs text-muted-foreground">
          Fica salvo no cadastro do cliente e vale para todos os títulos dele.
        </p>
      )}
    </Stack>
  );
}
