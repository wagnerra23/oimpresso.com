// @memcofre tela=/financeiro/configuracoes/contador module=Financeiro
// Onda 31 (2026-05-20) #57 US-FIN-037 — Portal Advisor contadores parceiros (Fase 1 MVP).
// Wave 4 (2026-05-31): migrado pra DS canon — PageHeader (shared) + FinanceiroSubNav +
// Input/Label/Button/Card/Alert/AlertDialog @/Components/ui. Removidos inputs hand-rolled,
// flash bg-blue cru e window.confirm nativo. Consent LGPD preservado (Art. 7º, II).

import AppShellV2 from '@/Layouts/AppShellV2';
import { useForm, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, FormEvent, ReactNode } from 'react';
import { UserPlus } from 'lucide-react';

import { PageHeader } from '@/Components/PageHeader';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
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

interface AccessRow {
  id: number;
  advisor_nome: string | null;
  advisor_email: string | null;
  advisor_cnpj_mascarado: string | null;
  granted_at: string | null;
  granted_at_label: string | null;
  can_view_unificado: boolean;
  can_view_reports: boolean;
  has_consent: boolean;
}

interface Props {
  accesses: AccessRow[];
  breadcrumbs: Array<{ label: string; href: string | null }>;
}

interface FlashShape {
  success?: string;
  error?: string;
  info?: string;
}

function Contador({ accesses }: Props) {
  const { props } = usePage<{ flash?: FlashShape }>();
  const flash = props.flash ?? {};
  const [showForm, setShowForm] = useState(false);
  const [revokeTarget, setRevokeTarget] = useState<AccessRow | null>(null);
  const [revogando, setRevogando] = useState(false);
  const cnpjRef = useRef<HTMLInputElement>(null);
  const addBtnRef = useRef<HTMLButtonElement>(null);

  // Abriu o formulário → foco no primeiro campo; fechou → foco volta ao botão que o abriu.
  const formAbertoAntes = useRef(false);
  useEffect(() => {
    if (showForm) cnpjRef.current?.focus();
    else if (formAbertoAntes.current) addBtnRef.current?.focus();
    formAbertoAntes.current = showForm;
  }, [showForm]);

  const form = useForm({
    cnpj_contador: '',
    nome: '',
    email: '',
    telefone: '',
    consent_lgpd: false,
    can_view_unificado: true,
    can_view_reports: true,
  });

  const submit = (e: FormEvent) => {
    e.preventDefault();
    form.post('/financeiro/configuracoes/contador/grant', {
      preserveScroll: true,
      onSuccess: () => {
        form.reset();
        setShowForm(false);
      },
      // Erro de validação: leva o foco ao primeiro campo com problema.
      onError: (errors) => {
        const primeiro = ['cnpj_contador', 'email', 'nome', 'telefone', 'consent_lgpd'].find(
          (k) => k in errors,
        );
        if (primeiro) document.getElementById(primeiro)?.focus();
      },
    });
  };

  const confirmRevoke = () => {
    if (!revokeTarget) return;
    setRevogando(true);
    router.delete(`/financeiro/configuracoes/contador/${revokeTarget.id}`, {
      preserveScroll: true,
      onFinish: () => {
        setRevogando(false);
        setRevokeTarget(null);
      },
    });
  };

  return (
    <div className="fin-curadoria p-6 max-w-5xl mx-auto space-y-6">
      <PageHeader
        title="Contador Parceiro"
        subtitle="Adicione o contador da sua empresa pra ele acompanhar relatórios e visão unificada num portal próprio. Zero credenciais compartilhadas. Revogue a qualquer momento."
        actions={
          !showForm && (
            <Button ref={addBtnRef} onClick={() => setShowForm(true)}>
              <UserPlus className="h-4 w-4" />
              Adicionar contador
            </Button>
          )
        }
        below={<FinanceiroAbas active="contador" />}
      />

      {flash.success && (
        <Alert role="status">
          <AlertDescription>{flash.success}</AlertDescription>
        </Alert>
      )}
      {flash.info && (
        <Alert role="status">
          <AlertDescription>{flash.info}</AlertDescription>
        </Alert>
      )}
      {flash.error && (
        <Alert variant="destructive" role="alert">
          <AlertDescription>{flash.error}</AlertDescription>
        </Alert>
      )}

      {showForm && (
        <Card>
          <CardContent>
            <form
              onSubmit={submit}
              className="space-y-4"
              aria-labelledby="contador-form-titulo"
              aria-busy={form.processing || undefined}
            >
              <h2 id="contador-form-titulo" className="text-base font-semibold">
                Conceder novo acesso
              </h2>
              <p className="text-xs text-muted-foreground">
                O contador recebe acesso somente leitura a um portal próprio. Nenhuma senha sua é compartilhada.
              </p>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div className="space-y-1.5">
                  <Label htmlFor="cnpj_contador">CNPJ do contador (14 dígitos)</Label>
                  <Input
                    ref={cnpjRef}
                    id="cnpj_contador"
                    type="text"
                    inputMode="numeric"
                    autoComplete="off"
                    value={form.data.cnpj_contador}
                    onChange={(e) =>
                      form.setData('cnpj_contador', e.target.value.replace(/\D/g, '').slice(0, 14))
                    }
                    placeholder="00000000000000"
                    maxLength={14}
                    aria-invalid={!!form.errors.cnpj_contador}
                    aria-describedby={form.errors.cnpj_contador ? 'cnpj_contador-erro' : undefined}
                    required
                  />
                  {form.errors.cnpj_contador && (
                    <p id="cnpj_contador-erro" role="alert" className="text-xs text-destructive">
                      {form.errors.cnpj_contador}
                    </p>
                  )}
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="email">E-mail</Label>
                  <Input
                    id="email"
                    type="email"
                    autoComplete="email"
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                    aria-invalid={!!form.errors.email}
                    aria-describedby={form.errors.email ? 'email-erro' : undefined}
                    required
                  />
                  {form.errors.email && (
                    <p id="email-erro" role="alert" className="text-xs text-destructive">
                      {form.errors.email}
                    </p>
                  )}
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="nome">Nome completo</Label>
                  <Input
                    id="nome"
                    type="text"
                    value={form.data.nome}
                    onChange={(e) => form.setData('nome', e.target.value)}
                    aria-invalid={!!form.errors.nome}
                    aria-describedby={form.errors.nome ? 'nome-erro' : undefined}
                    required
                  />
                  {form.errors.nome && (
                    <p id="nome-erro" role="alert" className="text-xs text-destructive">
                      {form.errors.nome}
                    </p>
                  )}
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="telefone">Telefone (opcional)</Label>
                  <Input
                    id="telefone"
                    type="tel"
                    autoComplete="tel"
                    value={form.data.telefone}
                    onChange={(e) => form.setData('telefone', e.target.value)}
                    placeholder="(00) 00000-0000"
                  />
                </div>
              </div>

              <fieldset className="space-y-2">
                <legend className="text-sm font-medium">Escopo de acesso</legend>
                <div className="flex items-center gap-2 text-sm">
                  <Checkbox
                    id="can_view_unificado"
                    checked={form.data.can_view_unificado}
                    onCheckedChange={(v) => form.setData('can_view_unificado', v === true)}
                  />
                  <Label htmlFor="can_view_unificado" variant="shadcn" className="font-normal cursor-pointer">
                    Pode ver Visão Unificada
                  </Label>
                </div>
                <div className="flex items-center gap-2 text-sm">
                  <Checkbox
                    id="can_view_reports"
                    checked={form.data.can_view_reports}
                    onCheckedChange={(v) => form.setData('can_view_reports', v === true)}
                  />
                  <Label htmlFor="can_view_reports" variant="shadcn" className="font-normal cursor-pointer">
                    Pode ver Relatórios (DRE / Fluxo)
                  </Label>
                </div>
              </fieldset>

              <div className="flex items-start gap-2 text-sm border-t pt-4">
                <Checkbox
                  id="consent_lgpd"
                  className="mt-0.5"
                  checked={form.data.consent_lgpd}
                  onCheckedChange={(v) => form.setData('consent_lgpd', v === true)}
                  required
                  aria-invalid={!!form.errors.consent_lgpd}
                  aria-describedby={form.errors.consent_lgpd ? 'consent_lgpd-erro' : undefined}
                />
                <label htmlFor="consent_lgpd" className="cursor-pointer">
                  <strong>Consentimento LGPD:</strong> declaro estar ciente que estou compartilhando
                  dados financeiros desta empresa com o contador acima, exclusivamente para fins
                  contábeis. O acesso é somente leitura, revogável a qualquer momento, e a ação fica
                  registrada em log de auditoria. (LGPD Art. 7º, II.)
                </label>
              </div>
              {form.errors.consent_lgpd && (
                <p id="consent_lgpd-erro" role="alert" className="text-xs text-destructive">
                  {form.errors.consent_lgpd}
                </p>
              )}

              <div className="flex justify-end gap-2 pt-2">
                <Button
                  type="button"
                  variant="ghost"
                  onClick={() => {
                    form.reset();
                    setShowForm(false);
                  }}
                  disabled={form.processing}
                >
                  Cancelar
                </Button>
                <Button type="submit" disabled={form.processing}>
                  {form.processing ? 'Concedendo…' : 'Conceder acesso'}
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>
      )}

      <Card className="py-0 gap-0 overflow-hidden">
        <header className="border-b px-5 py-3">
          <h2 className="text-base font-semibold">Acessos ativos ({accesses.length})</h2>
        </header>
        {accesses.length === 0 ? (
          <div className="px-5 py-8 text-center text-sm text-muted-foreground">
            <p className="m-0">Nenhum contador com acesso ainda.</p>
            {!showForm && (
              <Button variant="outline" size="sm" className="mt-3" onClick={() => setShowForm(true)}>
                <UserPlus className="h-4 w-4" />
                Adicionar contador
              </Button>
            )}
          </div>
        ) : (
          <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <caption className="sr-only">Contadores com acesso ativo ao financeiro desta empresa</caption>
            <thead className="bg-muted/50">
              <tr className="text-left">
                <th scope="col" className="px-4 py-2 font-medium">Nome</th>
                <th scope="col" className="px-4 py-2 font-medium">E-mail</th>
                <th scope="col" className="px-4 py-2 font-medium">CNPJ</th>
                <th scope="col" className="px-4 py-2 font-medium">Acesso desde</th>
                <th scope="col" className="px-4 py-2 font-medium">Escopo</th>
                <th scope="col" className="px-4 py-2 font-medium text-right">Ações</th>
              </tr>
            </thead>
            <tbody>
              {accesses.map((a) => (
                <tr key={a.id} className="border-t">
                  <td className="px-4 py-3">{a.advisor_nome ?? '—'}</td>
                  <td className="px-4 py-3 text-muted-foreground">{a.advisor_email ?? '—'}</td>
                  <td className="px-4 py-3 font-mono text-xs">{a.advisor_cnpj_mascarado ?? '—'}</td>
                  <td className="px-4 py-3">{a.granted_at_label ?? '—'}</td>
                  <td className="px-4 py-3 text-xs">
                    <span className="inline-flex flex-wrap gap-1">
                      {a.can_view_unificado && <Badge variant="secondary">Visão Unificada</Badge>}
                      {a.can_view_reports && <Badge variant="secondary">Relatórios</Badge>}
                      {!a.can_view_unificado && !a.can_view_reports && (
                        <span className="text-muted-foreground">Nenhuma visão liberada</span>
                      )}
                      {!a.has_consent && <Badge variant="destructive">Sem consentimento LGPD</Badge>}
                    </span>
                  </td>
                  <td className="px-4 py-3 text-right">
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      className="text-destructive hover:text-destructive"
                      onClick={() => setRevokeTarget(a)}
                      aria-label={`Revogar acesso de ${a.advisor_nome ?? 'contador'}`}
                    >
                      Revogar
                    </Button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          </div>
        )}
      </Card>

      <AlertDialog open={revokeTarget !== null} onOpenChange={(open) => !open && setRevokeTarget(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Revogar acesso do contador?</AlertDialogTitle>
            <AlertDialogDescription>
              {revokeTarget?.advisor_nome ?? 'O contador'} perderá acesso a este negócio
              imediatamente. A ação fica registrada em log de auditoria (LGPD) e pode ser
              concedida novamente depois.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={revogando}>Cancelar</AlertDialogCancel>
            <AlertDialogAction variant="destructive" onClick={confirmRevoke} disabled={revogando}>
              {revogando ? 'Revogando…' : 'Revogar acesso'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}

Contador.layout = (page: ReactNode) => (
  <AppShellV2
    title="Financeiro — Contador Parceiro"
    breadcrumbItems={[
      { label: 'Financeiro', href: '/financeiro' },
      { label: 'Configurações' },
      { label: 'Contador' },
    ]}
  >
    <div className="fin-cowork">{page}</div>
  </AppShellV2>
);

export default Contador;
