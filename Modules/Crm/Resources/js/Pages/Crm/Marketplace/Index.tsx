// @memcofre
//   tela: /crm/b2b-marketplace
//   module: Crm
//   stories: Marketplace B2B (CrmMarketplaceController@index · Blade → Inertia, Onda 1)
//   permissao: Admin do negócio e constants.enable_b2b_marketplace (mesma trava das três ações)
//
// Integração Exporters India: credenciais da conta, a quem atribuir o acompanhamento e a fonte dos leads importados.
// Charter: ./Index.charter.md · Casos: ./Index.casos.md · RUNBOOK: memory/requisitos/Crm/RUNBOOK-marketplace.md
// Âncora de design: prototipo-ui/cowork/Wagner/crm-blade-telas.jsx → Marketplace()
//
// Atrás da flag useV2CrmMarketplace (default ligado, decisão [F] 2026-11-27). Salva pelo mesmo
// POST /crm/save-marketplace e importa por POST /crm/import-leads (onda F-backend; o GET fica para a Blade); `?classico=1` devolve a Blade.
//
// Onda F de usabilidade (2026-12-14): cartão do CRM, erro ligado ao campo (aria-invalid +
// aria-describedby), usuários num fieldset com legenda, placeholder no vocabulário do usuário,
// motivo do "Importar leads" desativado escrito ao lado (não só no title), aviso de salvo, e a lista
// de fontes montada dentro do `.cockpit` (tokens do DS).

import AppShellV2 from '@/Layouts/AppShellV2';
import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Grid, Inline, Stack } from '@/Components/layout';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CrmCartao, CrmMini } from '../_components/CrmBlocos';
import { useCockpit } from '@/Hooks/useCockpit';

interface Opcao { value: string; label: string }
interface Config { chave: string; email: string; usuarios: string[]; fonte: string }
interface Importacao {
  recebidas: number; leads_novos: number; leads_existentes: number; acompanhamentos: number; ja_importadas: number; sem_email: number;
}
interface Props {
  config: Config | null;
  usuarios: Opcao[];
  fontes: Opcao[];
  /** Resumo da última importação (onda F-backend, UC-CRMMKT-07): só contagens. */
  importacao?: Importacao | null;
}

const SEM_FONTE = '__sem_fonte__';

export default function MarketplaceIndex({ config, usuarios, fontes, importacao }: Props) {
  const [importando, setImportando] = useState(false);
  const form = useForm({
    marketplace: 'exportersindia',
    site_key: config?.chave ?? '',
    site_id: config?.email ?? '',
    assigned_users: config?.usuarios ?? [],
    crm_source_id: config?.fonte ?? '',
  });

  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/crm/save-marketplace', { preserveScroll: true });
  };

  const alternarUsuario = (id: string, marcado: boolean) => {
    const atual = form.data.assigned_users;
    form.setData('assigned_users', marcado ? [...atual, id] : atual.filter((u) => u !== id));
  };

  const cockpit = useCockpit();
  const erro = (campo: string) => (form.errors as Record<string, string | undefined>)[campo];
  const erroUsuarios = erro('assigned_users') || erro('assigned_users.0');
  /** Liga o erro ao campo: `aria-invalid` + `aria-describedby` apontando para a mensagem. */
  const ligar = (campo: string, msg?: string) => (msg ? { 'aria-invalid': true as const, 'aria-describedby': `mkt-erro-${campo}` } : {});

  return (
    <div className="flex flex-col">
      <CrmCabecalho aba="Marketplace B2B" />

      {/* Corpo = `.pb-body` do protótipo, o mesmo de Leads e Acompanhamentos. */}
      <Stack gap={3} className="px-6 pt-4 pb-7" data-contract="crm-corpo">
        <Alert>
          <AlertTitle>Integração externa</AlertTitle>
          <AlertDescription>A chave e o e-mail vêm do painel do marketplace. Os leads importados entram com a fonte escolhida e já atribuídos.</AlertDescription>
        </Alert>

        <CrmCartao data-contract="crm-marketplace" titulo="Exporters India">
          <Stack asChild gap={4}>
            <form onSubmit={salvar}>
              <Grid min="md" gap={4}>
                <Stack gap={1}>
                  <Label htmlFor="mkt-chave">Chave *</Label>
                  <Input id="mkt-chave" value={form.data.site_key} onChange={(e) => form.setData('site_key', e.target.value)}
                    placeholder="Cole a chave do painel do marketplace" required {...ligar('site_key', erro('site_key'))} />
                  <Erro campo="site_key" msg={erro('site_key')} />
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="mkt-email">E-mail *</Label>
                  <Input id="mkt-email" type="email" value={form.data.site_id} onChange={(e) => form.setData('site_id', e.target.value)}
                    placeholder="conta@exportersindia.com" required {...ligar('site_id', erro('site_id'))} />
                  <Erro campo="site_id" msg={erro('site_id')} />
                </Stack>
                <fieldset className="m-0 flex min-w-0 flex-col gap-1 border-0 p-0" aria-describedby={erroUsuarios ? 'mkt-erro-assigned_users' : undefined}>
                  <legend className="mb-1 text-sm font-medium">Acompanhamento atribuído a *</legend>
                  <Stack gap={1} className="max-h-48 overflow-y-auto rounded-md border p-2">
                    {usuarios.length === 0 ? <p className="text-xs text-muted-foreground">Nenhum usuário no negócio para atribuir.</p> : null}
                    {usuarios.map((u) => (
                      <Inline key={u.value} gap={2} asChild>
                        <label className="text-sm">
                          <Checkbox checked={form.data.assigned_users.includes(u.value)} onCheckedChange={(v) => alternarUsuario(u.value, v === true)} />
                          {u.label}
                        </label>
                      </Inline>
                    ))}
                  </Stack>
                  <Erro campo="assigned_users" msg={erroUsuarios} />
                </fieldset>
                <Stack gap={1}>
                  <Label htmlFor="mkt-fonte">Fonte</Label>
                  <Select value={form.data.crm_source_id || SEM_FONTE} onValueChange={(v) => form.setData('crm_source_id', v === SEM_FONTE ? '' : v)}>
                    <SelectTrigger id="mkt-fonte" {...ligar('crm_source_id', erro('crm_source_id'))}><SelectValue placeholder="Selecione" /></SelectTrigger>
                    <SelectContent container={cockpit}>
                      <SafeSelectItem value={SEM_FONTE}>Sem fonte</SafeSelectItem>
                      {fontes.filter((f) => f.value).map((f) => <SafeSelectItem key={f.value} value={f.value}>{f.label}</SafeSelectItem>)}
                    </SelectContent>
                  </Select>
                  <Erro campo="crm_source_id" msg={erro('crm_source_id')} />
                </Stack>
              </Grid>

              <Inline gap={2} justify="end" wrap>
                {form.recentlySuccessful ? <span role="status" className="text-xs text-success">Configuração salva.</span> : null}
                {!config ? <span id="mkt-importar-ajuda" className="text-xs text-muted-foreground">Salve a configuração antes de importar.</span> : null}
                <Button type="button" variant="outline" size="sm" disabled={!config || form.processing}
                  aria-describedby={config ? undefined : 'mkt-importar-ajuda'}
                  onClick={() => router.post('/crm/import-leads', {}, {
                    preserveScroll: true, onStart: () => setImportando(true), onFinish: () => setImportando(false),
                  })}>{importando ? 'Importando…' : 'Importar leads'}</Button>
                <Button type="submit" size="sm" disabled={form.processing}>{form.processing ? 'Salvando…' : 'Salvar'}</Button>
              </Inline>
            </form>
          </Stack>
        </CrmCartao>

        {importacao ? (
          <CrmCartao data-contract="crm-marketplace-importacao" titulo="O que entrou na última importação">
            <CrmMini linhas={[
              ['Consultas recebidas', importacao.recebidas],
              ['Leads novos', importacao.leads_novos],
              ['Leads que já existiam', importacao.leads_existentes],
              ['Acompanhamentos criados', importacao.acompanhamentos],
              ['Consultas já importadas antes (puladas)', importacao.ja_importadas],
              ['Consultas sem e-mail (puladas)', importacao.sem_email],
            ]} />
          </CrmCartao>
        ) : null}
      </Stack>
    </div>
  );
}

function Erro({ campo, msg }: { campo: string; msg?: string }) {
  return msg ? <p id={`mkt-erro-${campo}`} className="text-xs text-destructive">{msg}</p> : null;
}

MarketplaceIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
