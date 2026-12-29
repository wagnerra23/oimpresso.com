// FIN-004 — Atualizar cobranca recorrente
// HITL pending Wagner. Cuidado biz=4 prod ROTA LIVRE.
// Charter: ./AssinaturaAtualizar.charter.md (draft).

import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Badge } from '@/Components/ui/badge';
import { Alert, AlertTitle, AlertDescription } from '@/Components/ui/alert';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { PageHeader } from '@/Components/PageHeader';
import { fmtDataBr } from '@/Lib/datetime-br';
import { toast } from 'sonner';

interface Assinatura {
  id: number;
  plano: string | null;
  status: string;
  next_due_date: string | null;
  valor_atual: number | string | null;
  ciclo_atual: string | null;
  forma_pagamento_atual: string;
}

interface Props {
  assinaturas: Assinatura[];
}

const CICLOS = ['mensal', 'trimestral', 'semestral', 'anual'] as const;
const FORMAS = ['boleto', 'pix', 'cartao'] as const;

// Rótulos de exibição — o valor enviado no PATCH continua o código cru (contrato do Request).
const CICLO_LABEL: Record<string, string> = {
  mensal: 'Mensal',
  trimestral: 'Trimestral',
  semestral: 'Semestral',
  anual: 'Anual',
};
const FORMA_LABEL: Record<string, string> = { boleto: 'Boleto', pix: 'Pix', cartao: 'Cartão' };
const rotuloCiclo = (c: string | null | undefined) => (c ? (CICLO_LABEL[c] ?? c) : '—');
const rotuloForma = (f: string | null | undefined) => (f ? (FORMA_LABEL[f] ?? f) : '—');
const rotuloStatus = (s: string) => (s ? s.charAt(0).toUpperCase() + s.slice(1) : '—');

const fmtBRL = (v: number | string | null) =>
  v === null || v === '' || v === undefined
    ? '—'
    : new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(v));

const statusVariant = (status: string): 'default' | 'secondary' | 'destructive' => {
  const s = status.toLowerCase();
  if (['ativa', 'ativo', 'active'].includes(s)) return 'default';
  if (['cancelada', 'cancelado', 'canceled', 'inadimplente', 'overdue', 'suspensa'].includes(s)) {
    return 'destructive';
  }
  return 'secondary';
};

interface DiffRow {
  label: string;
  from: string;
  to: string;
}

export default function AssinaturaAtualizar({ assinaturas }: Props) {
  const [selectedId, setSelectedId] = useState<string>('');
  const [valor, setValor] = useState<string>('');
  const [ciclo, setCiclo] = useState<string>('');
  const [forma, setForma] = useState<string>('');
  const [saving, setSaving] = useState(false);
  const [confirmando, setConfirmando] = useState(false);
  const [erros, setErros] = useState<Record<string, string>>({});
  const tituloEdicaoRef = useRef<HTMLHeadingElement>(null);

  const selected = useMemo(
    () => assinaturas.find((a) => String(a.id) === selectedId) ?? null,
    [assinaturas, selectedId],
  );

  const resetCampos = () => {
    setValor('');
    setCiclo('');
    setForma('');
    setErros({});
  };

  // Ao escolher uma assinatura, o foco vai para o formulário que acabou de aparecer
  // (quem navega por teclado não precisa procurar onde a edição começou).
  useEffect(() => {
    if (selectedId) tituloEdicaoRef.current?.focus();
  }, [selectedId]);

  const selecionar = (id: number) => {
    setSelectedId(String(id));
    resetCampos();
  };

  // Preview de impacto — diff valor/ciclo/forma antigo -> novo. Só conta como
  // mudança real (evita patch cego em prod biz=4).
  const changes = useMemo<DiffRow[]>(() => {
    if (!selected) return [];
    const rows: DiffRow[] = [];
    if (valor.trim() !== '' && Number(valor) !== Number(selected.valor_atual ?? NaN)) {
      rows.push({ label: 'Valor', from: fmtBRL(selected.valor_atual), to: fmtBRL(valor) });
    }
    if (ciclo && ciclo !== selected.ciclo_atual) {
      rows.push({ label: 'Ciclo', from: rotuloCiclo(selected.ciclo_atual), to: rotuloCiclo(ciclo) });
    }
    if (forma && forma !== selected.forma_pagamento_atual) {
      rows.push({
        label: 'Forma de pagamento',
        from: rotuloForma(selected.forma_pagamento_atual),
        to: rotuloForma(forma),
      });
    }
    return rows;
  }, [selected, valor, ciclo, forma]);

  const hasChanges = changes.length > 0;

  const onSubmit = () => {
    if (!selected) {
      toast.error('Selecione uma assinatura.');
      return;
    }
    if (!hasChanges) {
      toast.warning('Nenhuma alteração para aplicar.');
      return;
    }

    const payload: Record<string, string | number> = {};
    if (valor.trim() !== '') payload.valor = Number(valor);
    if (ciclo) payload.ciclo = ciclo;
    if (forma) payload.forma_pagamento = forma;

    setConfirmando(false);
    setSaving(true);
    router.patch(`/financeiro/assinaturas/${selected.id}`, payload, {
      preserveScroll: true,
      onSuccess: () => {
        toast.success('Cobrança atualizada.');
        resetCampos();
      },
      onError: (errors) => {
        setErros(errors as Record<string, string>);
        const first = Object.values(errors)[0];
        toast.error(
          typeof first === 'string'
            ? first
            : 'Não foi possível atualizar a cobrança. Confira os campos e tente de novo.',
        );
      },
      onFinish: () => setSaving(false),
    });
  };

  return (
    <>
      <div className="fin-cowork">
        <div className="fin-curadoria vendas-aplus container mx-auto max-w-3xl space-y-6 py-6">
          {/* Onda Wave 4 — header legacy os-page-h/fin-page-h -> PageHeader canon */}
          <PageHeader
            title="Atualizar cobrança"
            subtitle="Altere valor, ciclo ou forma de pagamento de uma assinatura ativa. Confira o impacto antes de salvar."
            actions={
              <Badge variant="outline">
                {assinaturas.length} {assinaturas.length === 1 ? 'assinatura' : 'assinaturas'}
              </Badge>
            }
          />

          {/* Tabela de assinaturas — overview + seleção por linha */}
          <div className="overflow-x-auto rounded-md border">
            <table className="w-full text-sm">
              <caption className="sr-only">
                Assinaturas da empresa. Escolha uma linha para editar a cobrança.
              </caption>
              <thead className="bg-muted/50">
                <tr className="text-left">
                  <th scope="col" className="px-4 py-2 font-medium w-10">
                    <span className="sr-only">Selecionar</span>
                  </th>
                  <th scope="col" className="px-4 py-2 font-medium">Assinatura</th>
                  <th scope="col" className="px-4 py-2 font-medium">Status</th>
                  <th scope="col" className="px-4 py-2 font-medium text-right">Valor atual</th>
                  <th scope="col" className="px-4 py-2 font-medium">Ciclo</th>
                  <th scope="col" className="px-4 py-2 font-medium">Forma</th>
                  <th scope="col" className="px-4 py-2 font-medium">Próx. venc.</th>
                </tr>
              </thead>
              <tbody>
                {assinaturas.length === 0 && (
                  <tr>
                    <td colSpan={7} className="px-4 py-8 text-center text-muted-foreground">
                      <p className="font-medium text-foreground">Nenhuma assinatura ativa encontrada.</p>
                      <p className="mt-1 text-xs">
                        Só aparecem aqui as assinaturas recorrentes ativas desta empresa.
                      </p>
                    </td>
                  </tr>
                )}
                {assinaturas.map((a) => {
                  const isSelected = String(a.id) === selectedId;
                  return (
                    <tr
                      key={a.id}
                      onClick={() => selecionar(a.id)}
                      aria-selected={isSelected}
                      className={`cursor-pointer border-t transition-colors ${
                        isSelected ? 'bg-muted/60' : 'hover:bg-muted/30'
                      }`}
                    >
                      <td className="px-4 py-3">
                        {/* radio nativo: seleção de linha em tabela (1 assinatura/vez); RadioGroup do DS não encapsula linhas de <table> */}
                        {/* eslint-disable no-restricted-syntax */}
                        <input
                          type="radio"
                          name="assinatura"
                          checked={isSelected}
                          onChange={() => selecionar(a.id)}
                          aria-label={`Selecionar assinatura #${a.id} ${a.plano ?? 'sem plano'}`}
                          className="accent-primary"
                        />
                        {/* eslint-enable no-restricted-syntax */}
                      </td>
                      <td className="px-4 py-3 font-medium">
                        #{a.id} {a.plano ?? 'Sem plano'}
                      </td>
                      <td className="px-4 py-3">
                        <Badge variant={statusVariant(a.status)}>{rotuloStatus(a.status)}</Badge>
                      </td>
                      <td className="px-4 py-3 text-right tabular-nums">{fmtBRL(a.valor_atual)}</td>
                      <td className="px-4 py-3 text-muted-foreground">{rotuloCiclo(a.ciclo_atual)}</td>
                      <td className="px-4 py-3 text-muted-foreground">
                        {rotuloForma(a.forma_pagamento_atual)}
                      </td>
                      <td className="px-4 py-3 text-muted-foreground tabular-nums">
                        {a.next_due_date ? fmtDataBr(a.next_due_date) : '—'}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          {/* Formulário de edição — só após selecionar uma linha */}
          {selected && (
            <Card>
              <CardContent className="space-y-4 pt-6">
                <div className="space-y-1">
                  <h2
                    ref={tituloEdicaoRef}
                    tabIndex={-1}
                    className="m-0 text-sm font-medium outline-none"
                  >
                    Editando #{selected.id} {selected.plano ?? 'Sem plano'}
                  </h2>
                  <p className="text-xs text-muted-foreground">
                    Atual: {fmtBRL(selected.valor_atual)} · {rotuloCiclo(selected.ciclo_atual)} ·{' '}
                    {rotuloForma(selected.forma_pagamento_atual)}. Deixe em branco o que não muda.
                  </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                  <div className="space-y-2">
                    <Label htmlFor="valor">Novo valor (R$)</Label>
                    <Input
                      id="valor"
                      type="number"
                      min="0.01"
                      step="0.01"
                      value={valor}
                      onChange={(e) => setValor(e.target.value)}
                      placeholder="Manter atual"
                      aria-invalid={erros.valor ? true : undefined}
                      aria-describedby={erros.valor ? 'valor-erro' : undefined}
                    />
                    {erros.valor && (
                      <p id="valor-erro" role="alert" className="m-0 text-xs text-destructive">
                        {erros.valor}
                      </p>
                    )}
                  </div>

                  <div className="space-y-2">
                    <Label htmlFor="ciclo">Novo ciclo</Label>
                    <Select value={ciclo} onValueChange={setCiclo}>
                      <SelectTrigger
                        id="ciclo"
                        aria-invalid={erros.ciclo ? true : undefined}
                        aria-describedby={erros.ciclo ? 'ciclo-erro' : undefined}
                      >
                        <SelectValue placeholder="Manter atual" />
                      </SelectTrigger>
                      <SelectContent>
                        {CICLOS.map((c) => (
                          <SelectItem key={c} value={c}>
                            {rotuloCiclo(c)}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    {erros.ciclo && (
                      <p id="ciclo-erro" role="alert" className="m-0 text-xs text-destructive">
                        {erros.ciclo}
                      </p>
                    )}
                  </div>

                  <div className="space-y-2">
                    <Label htmlFor="forma">Forma de pagamento</Label>
                    <Select value={forma} onValueChange={setForma}>
                      <SelectTrigger
                        id="forma"
                        aria-invalid={erros.forma_pagamento ? true : undefined}
                        aria-describedby={erros.forma_pagamento ? 'forma-erro' : undefined}
                      >
                        <SelectValue placeholder="Manter atual" />
                      </SelectTrigger>
                      <SelectContent>
                        {FORMAS.map((f) => (
                          <SelectItem key={f} value={f}>
                            {rotuloForma(f)}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    {erros.forma_pagamento && (
                      <p id="forma-erro" role="alert" className="m-0 text-xs text-destructive">
                        {erros.forma_pagamento}
                      </p>
                    )}
                  </div>
                </div>

                {/* Preview de impacto — diff antes de salvar (prod biz=4) */}
                {hasChanges ? (
                  <Alert data-testid="assinatura-impacto">
                    <AlertTitle>Impacto desta alteração</AlertTitle>
                    <AlertDescription>
                      <ul className="space-y-1">
                        {changes.map((c) => (
                          <li key={c.label} className="text-sm">
                            <span className="font-medium text-foreground">{c.label}:</span>{' '}
                            <span className="text-muted-foreground line-through">{c.from}</span>
                            {' → '}
                            <span className="font-medium text-foreground">{c.to}</span>
                          </li>
                        ))}
                      </ul>
                    </AlertDescription>
                  </Alert>
                ) : (
                  <p className="text-xs text-muted-foreground">
                    Altere ao menos um campo para ver o impacto e habilitar o salvamento.
                  </p>
                )}

                <div className="flex justify-end gap-2 pt-2">
                  <Button variant="outline" onClick={resetCampos} disabled={saving || !hasChanges}>
                    Limpar
                  </Button>
                  <Button
                    onClick={() => setConfirmando(true)}
                    disabled={saving || !hasChanges}
                    aria-busy={saving || undefined}
                  >
                    {saving ? 'Atualizando…' : 'Atualizar cobrança'}
                  </Button>
                </div>
              </CardContent>
            </Card>
          )}

          {/* Confirmação explícita: a cobrança é de cliente real e o PATCH vale para os próximos vencimentos. */}
          <AlertDialog open={confirmando} onOpenChange={setConfirmando}>
            <AlertDialogContent>
              <AlertDialogHeader>
                <AlertDialogTitle>Confirmar alteração da cobrança?</AlertDialogTitle>
                <AlertDialogDescription>
                  {selected ? `Assinatura #${selected.id} ${selected.plano ?? 'sem plano'}. ` : ''}
                  Vale para as próximas cobranças. Nada é cobrado agora.
                </AlertDialogDescription>
              </AlertDialogHeader>
              <ul className="m-0 space-y-1 pl-0 text-sm list-none">
                {changes.map((c) => (
                  <li key={c.label}>
                    <span className="font-medium">{c.label}:</span>{' '}
                    <span className="text-muted-foreground line-through">{c.from}</span>
                    {' → '}
                    <span className="font-medium">{c.to}</span>
                  </li>
                ))}
              </ul>
              <AlertDialogFooter>
                <AlertDialogCancel>Voltar</AlertDialogCancel>
                <AlertDialogAction onClick={onSubmit}>Confirmar alteração</AlertDialogAction>
              </AlertDialogFooter>
            </AlertDialogContent>
          </AlertDialog>
        </div>
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
AssinaturaAtualizar.layout = (page: ReactNode) => <AppShellV2 title="Atualizar cobrança">{page}</AppShellV2>;
