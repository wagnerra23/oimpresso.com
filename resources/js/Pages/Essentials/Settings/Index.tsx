// @docvault
//   tela: /hrm/settings
//   module: Essentials
//   status: implementada
//   rules: R-ESSE-001
//   adrs: arq/0001
//   tests: Modules/Essentials/Tests/Feature/SettingsIndexTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Hash, RotateCcw, Save, Target } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/Components/ui/card';
import { FieldError } from '@/Components/ui/field-state';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { rotuloAtalhoSalvar, useAtalhoSalvar, useAvisoAlteracoes } from '../_components/formulario';

interface Settings {
  leave_ref_no_prefix: string;
  leave_instructions: string;
  payroll_ref_no_prefix: string;
  essentials_todos_prefix: string;
  calculate_sales_target_commission_without_tax: boolean;
  licenca_sem_sobrepor: boolean;
  licenca_por_outra_pessoa: boolean;
  folha_uma_por_mes: boolean;
  folha_sem_quem_saiu: boolean;
  folha_licenca_aprovada: boolean;
  ferias_regras_clt: boolean;
  limite_ausentes_setor: number;
}

interface Props {
  settings: Settings;
}

const REGRAS_DE_PESSOAS = [
  { chave: 'licenca_sem_sobrepor', rotulo: 'Recusar dois pedidos no mesmo período', ajuda: 'Desligado, a tela só avisa que a pessoa já tem um pedido nesses dias.' },
  { chave: 'licenca_por_outra_pessoa', rotulo: 'Ninguém aprova o próprio pedido', ajuda: 'Vale quando há outra pessoa na empresa que pode aprovar.' },
  { chave: 'folha_uma_por_mes', rotulo: 'Uma folha por pessoa e mês', ajuda: 'Desligado, o sistema aceita gerar a segunda folha do mesmo mês.' },
  { chave: 'folha_sem_quem_saiu', rotulo: 'Tirar da folha quem já saiu', ajuda: 'A folha nova lista quem saiu só até o mês seguinte à saída. Desligado, lista todos.' },
  { chave: 'folha_licenca_aprovada', rotulo: 'Contar na folha só licença aprovada', ajuda: 'Conta os dias aprovados que caem no mês. Desligado, conta todo pedido que cabe inteiro no mês, mesmo sem aprovação.' },
] as const;

// O servidor recusa prefixo acima de 32 caracteres (UC-ESET-04). A tela avisa antes de enviar.
const MAX_PREFIXO = 32;

type ChavePrefixo = 'essentials_todos_prefix' | 'leave_ref_no_prefix' | 'payroll_ref_no_prefix';

// Rótulos e ajudas literais do protótipo (`hrm-extras.jsx` → `Config`, UI-0029).
const PREFIXOS: Record<ChavePrefixo, { id: string; rotulo: string; exemplo: string; ajuda: string }> = {
  leave_ref_no_prefix: { id: 'leave-prefix', rotulo: 'Prefixo do número de referência', exemplo: 'Ex: LV', ajuda: `máx. ${MAX_PREFIXO} caracteres` },
  payroll_ref_no_prefix: { id: 'payroll-prefix', rotulo: 'Prefixo da folha', exemplo: 'Ex: PY', ajuda: 'vale para as próximas folhas' },
  essentials_todos_prefix: { id: 'todo-prefix', rotulo: 'Prefixo das tarefas', exemplo: 'Ex: TASK', ajuda: 'usado ao criar tarefa do Essentials' },
};
const CHAVES_PREFIXO = Object.keys(PREFIXOS) as ChavePrefixo[];

export default function SettingsIndex({ settings }: Props) {
  const form = useForm<Settings>(settings);
  useAvisoAlteracoes(form.isDirty);
  const atalho = rotuloAtalhoSalvar();

  const prefixoLongo = CHAVES_PREFIXO.some((k) => (form.data[k] ?? '').length > MAX_PREFIXO);

  const salvar = () => {
    if (form.processing) return;
    if (prefixoLongo) {
      toast.error(`Prefixo com mais de ${MAX_PREFIXO} caracteres — encurte o campo destacado.`);
      return;
    }
    form.post('/hrm/settings', {
      preserveScroll: true,
      onSuccess: () => {
        form.setDefaults();
        toast.success('Configurações salvas. Os novos prefixos valem para os próximos registros.');
      },
      onError: () => toast.error('Não foi possível salvar. Corrija os campos destacados e tente de novo.'),
    });
  };

  useAtalhoSalvar(salvar);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    salvar();
  };

  const erro = (chave: keyof Settings) => (form.errors as Record<string, string | undefined>)[chave];

  const campoPrefixo = (chave: ChavePrefixo) => {
    const p = PREFIXOS[chave];
    const valor = form.data[chave] ?? '';
    const longo = valor.length > MAX_PREFIXO;
    const msg = erro(chave) ?? (longo ? `Use no máximo ${MAX_PREFIXO} caracteres (${valor.length} agora).` : undefined);
    return (
      <Stack gap={1}>
        <Label htmlFor={p.id}>{p.rotulo}</Label>
        <Input
          id={p.id}
          value={valor}
          onChange={(e) => form.setData(chave, e.target.value)}
          placeholder={p.exemplo}
          aria-invalid={msg ? true : undefined}
          aria-describedby={`${p.id}-ajuda`}
        />
        {msg ? (
          <FieldError id={`${p.id}-ajuda`}>{msg}</FieldError>
        ) : (
          <p id={`${p.id}-ajuda`} className="text-xs text-muted-foreground">{p.ajuda}</p>
        )}
      </Stack>
    );
  };

  return (
    <>
      <PageHeader
        title="Configurações"
        subtitle="Prefixos de referência, instruções de afastamento e preferências do módulo"
        below={<ModuleTabs modulo="HRM" />}
      />

      <form onSubmit={submit} aria-describedby="settings-estado">
        <Stack gap={4}>
          <Grid fit="md" gap={4}>
            <Card>
              <CardHeader>
                <CardTitle className="text-base">Licenças</CardTitle>
              </CardHeader>
              <CardContent>
                <Stack gap={4}>
                  {campoPrefixo('leave_ref_no_prefix')}
                  <Stack gap={1}>
                    <Label htmlFor="leave-instr">Instruções ao colaborador</Label>
                    <Textarea
                      id="leave-instr"
                      rows={4}
                      value={form.data.leave_instructions ?? ''}
                      onChange={(e) => form.setData('leave_instructions', e.target.value)}
                      placeholder="Ex: Solicitações devem ser feitas com 48h de antecedência…"
                      aria-describedby="leave-instr-ajuda"
                      aria-invalid={erro('leave_instructions') ? true : undefined}
                    />
                    {erro('leave_instructions') ? (
                      <FieldError id="leave-instr-ajuda">{erro('leave_instructions')}</FieldError>
                    ) : (
                      <p id="leave-instr-ajuda" className="text-xs text-muted-foreground">aparece no formulário de pedido de licença</p>
                    )}
                  </Stack>
                </Stack>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle className="text-base">
                  <Inline gap={2} asChild><span><Hash size={16} aria-hidden /> Folha e tarefas</span></Inline>
                </CardTitle>
                <CardDescription className="text-xs">Mudar um prefixo não renumera o que já existe.</CardDescription>
              </CardHeader>
              <CardContent>
                <Stack gap={4}>
                  {campoPrefixo('payroll_ref_no_prefix')}
                  {campoPrefixo('essentials_todos_prefix')}
                </Stack>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle className="text-base">Regras</CardTitle>
              </CardHeader>
              <CardContent>
                <Stack gap={3}>
                  <Inline align="start" gap={3}>
                    <Switch
                      id="sw-sales"
                      checked={form.data.calculate_sales_target_commission_without_tax}
                      onCheckedChange={(v) => form.setData('calculate_sales_target_commission_without_tax', v)}
                      aria-describedby="sw-sales-ajuda"
                    />
                    <Stack gap={0}>
                      <Label htmlFor="sw-sales" className="cursor-pointer">
                        <Inline gap={1} asChild><span><Target size={12} aria-hidden /> Apurar comissão de meta sem imposto</span></Inline>
                      </Label>
                      <p id="sw-sales-ajuda" className="text-xs text-muted-foreground">
                        O vendido entra sem tributo no cálculo da faixa. Não recalcula comissões já apuradas.
                      </p>
                    </Stack>
                  </Inline>
                  {REGRAS_DE_PESSOAS.map((r) => (
                    <Inline key={r.chave} align="start" gap={3}>
                      <Switch id={`sw-${r.chave}`} checked={form.data[r.chave]} onCheckedChange={(v) => form.setData(r.chave, v)} aria-describedby={`sw-${r.chave}-ajuda`} />
                      <Stack gap={0}>
                        <Label htmlFor={`sw-${r.chave}`} className="cursor-pointer">{r.rotulo}</Label>
                        <p id={`sw-${r.chave}-ajuda`} className="text-xs text-muted-foreground">{r.ajuda}</p>
                      </Stack>
                    </Inline>
                  ))}
                  <Inline align="start" gap={3}>
                    <Switch
                      id="sw-ferias"
                      checked={form.data.ferias_regras_clt}
                      onCheckedChange={(v) => form.setData('ferias_regras_clt', v)}
                      aria-describedby="sw-ferias-ajuda"
                    />
                    <Stack gap={0}>
                      <Label htmlFor="sw-ferias" className="cursor-pointer">Recusar férias fora da CLT</Label>
                      <p id="sw-ferias-ajuda" className="text-xs text-muted-foreground">
                        Até três partes, uma de 14 dias e as outras de 5 ou mais, sem começar nos dois dias antes de feriado
                        ou domingo (art. 134). Desligado, o sistema só avisa.
                      </p>
                    </Stack>
                  </Inline>
                  <Stack gap={1}>
                    <Label htmlFor="limite-setor">Pessoas do mesmo setor fora ao mesmo tempo</Label>
                    <Input
                      id="limite-setor"
                      type="number"
                      min={0}
                      max={99}
                      className="w-24"
                      value={String(form.data.limite_ausentes_setor ?? 0)}
                      onChange={(e) => form.setData('limite_ausentes_setor', Number(e.target.value || 0))}
                      aria-describedby="limite-setor-ajuda"
                      aria-invalid={erro('limite_ausentes_setor') ? true : undefined}
                    />
                    {erro('limite_ausentes_setor')
                      ? <FieldError id="limite-setor-ajuda">{erro('limite_ausentes_setor')}</FieldError>
                      : <p id="limite-setor-ajuda" className="text-xs text-muted-foreground">0 = sem limite. Vale para pedido novo e para aprovar.</p>}
                  </Stack>
                  {/* Tolerâncias de ponto: aposentadas em 2026-09-24 — a jornada é do Ponto (ADR 0014 emenda). */}
                  <p className="text-xs text-muted-foreground">
                    Tolerância de marcação e localização obrigatória <b>saíram daqui</b>: a jornada é do Ponto, e lá a lei
                    fixa as duas (CLT Art. 58 §1º · REP-P, Portaria 671).
                  </p>
                </Stack>
              </CardContent>
            </Card>
          </Grid>

          {/* Barra de ações fixa: o botão fica à vista mesmo rolando, e diz se há algo pendente. */}
          <div className="sticky bottom-0 z-10 rounded-md border bg-background/95 px-4 py-3 shadow-sm backdrop-blur">
            <Inline gap={3} wrap>
              <Button
                type="submit"
                disabled={form.processing || !form.isDirty}
                className="gap-1.5"
                aria-keyshortcuts="Control+S Meta+S"
                title={`Salvar (${atalho})`}
              >
                <Save size={14} aria-hidden /> {form.processing ? 'Salvando…' : 'Salvar configurações'}
                <kbd className="ml-1 hidden rounded border border-current/30 px-1 text-[10px] opacity-70 sm:inline">{atalho}</kbd>
              </Button>
              <Button
                type="button"
                variant="ghost"
                disabled={!form.isDirty || form.processing}
                onClick={() => form.reset()}
                className="gap-1.5"
              >
                <RotateCcw size={14} aria-hidden /> Descartar alterações
              </Button>
              <p id="settings-estado" role="status" aria-live="polite" className="text-sm text-muted-foreground">
                {form.isDirty ? 'alterações não salvas' : 'Tudo salvo.'}
              </p>
            </Inline>
          </div>
        </Stack>
      </form>
    </>
  );
}

SettingsIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Configurações — Pessoas" breadcrumbItems={[{ label: 'Pessoas' }, { label: 'Configurações' }]}>
    {page}
  </AppShellV2>
);
