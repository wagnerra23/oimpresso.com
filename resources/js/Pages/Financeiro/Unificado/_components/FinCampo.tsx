// FinCampo — campo das gavetas de título da Visão unificada (criar, editar, baixar, boleto).
//
// Por que existe (QA de tela 2026-12-10): as quatro gavetas repetiam à mão
// `<label>` + controle + `<p className="text-destructive">` — o erro não era anunciado
// (sem role=alert), o controle não ficava marcado como inválido (sem aria-invalid /
// aria-describedby) e a dica não era lida junto do campo. Este wrapper faz as três coisas
// uma vez só, com o `Label` e o `FieldError` do Design System — o mesmo contrato do
// `Field` do cadastro de Cliente (golden do PT-02), mais o `htmlFor` que lá falta.
//
// Só apresentação: não lê nem transforma valor; o controle filho segue recebendo
// `value`/`onChange` de quem o usa.

import * as React from 'react';
import { Label } from '@/Components/ui/label';
import { FieldError, RequiredMark } from '@/Components/ui/field-state';
import { Stack } from '@/Components/layout';

interface FinCampoProps {
  /** id do controle (o `Label` aponta para ele com `htmlFor`). */
  id: string;
  label: React.ReactNode;
  /** Mensagem do servidor para este campo (Inertia `form.errors.x`). */
  error?: string;
  /** Texto de ajuda lido junto do campo (aria-describedby). */
  hint?: React.ReactNode;
  required?: boolean;
  children: React.ReactElement;
}

export function FinCampo({ id, label, error, hint, required = false, children }: FinCampoProps) {
  const hintId = `${id}-dica`;
  const errorId = `${id}-erro`;
  const child = children as React.ReactElement<Record<string, unknown>>;
  const describedBy = [
    child.props['aria-describedby'] as string | undefined,
    hint ? hintId : undefined,
    error ? errorId : undefined,
  ].filter(Boolean).join(' ');

  const controle = React.cloneElement(child, {
    ...(describedBy ? { 'aria-describedby': describedBy } : {}),
    ...(error ? { 'aria-invalid': true } : {}),
    ...(required ? { 'aria-required': true } : {}),
  });

  return (
    <Stack gap={1} data-campo={id}>
      <Label htmlFor={id} className="cw-label">
        {label}
        {required && <RequiredMark />}
      </Label>
      {controle}
      {hint && (
        <p id={hintId} className="text-[11px] leading-snug text-muted-foreground">
          {hint}
        </p>
      )}
      <FieldError id={errorId}>{error}</FieldError>
    </Stack>
  );
}

/**
 * Resumo dos erros que não têm campo na gaveta (ex.: `tipo`, ou erro geral do servidor).
 * role=alert: é lido assim que aparece. Não renderiza vazio.
 */
export function FinErrosSoltos({ errors, campos }: { errors: Record<string, string | undefined>; campos: string[] }) {
  const soltos = Object.entries(errors).filter(([k, v]) => v && !campos.includes(k));
  if (soltos.length === 0) return null;
  return (
    <div role="alert" className="rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-[12px] text-destructive-fg">
      {soltos.map(([k, v]) => <p key={k} className="m-0">{v}</p>)}
    </div>
  );
}
