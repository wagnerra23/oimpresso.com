// @memcofre
//   tela: /crm/settings
//   module: Crm
//   stories: thread Crm/15 (CrmSettingsController@index · Blade → Inertia)
//   permissao: superadmin | Admin#<negócio> com crm_module
//
// Configurações do CRM. Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Âncora de design: prototipo-ui/cowork/Wagner/crm-blade-telas.jsx → Config()
// Contrato: governance/design/contracts/crm-config.contract.json
//
// Atrás da flag useV2CrmConfiguracoes (default OFF). Grava pelo MESMO POST /crm/update-settings
// da Blade; `?classico=1` devolve o formulário Blade.

import AppShellV2 from '@/Layouts/AppShellV2';
import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CrmCartao } from '../_components/CrmBlocos';

const GRAVAR = '/crm/update-settings';

interface Props {
  configuracoes: { ativar_pedido: boolean; prefixo: string };
}

export default function ConfiguracoesIndex({ configuracoes }: Props) {
  const form = useForm({ ativar_pedido: configuracoes.ativar_pedido, prefixo: configuracoes.prefixo });
  // O backend responde o erro do prefixo pela chave do formulário HTML (`order_request_prefix`).
  const erros = form.errors as Record<string, string | undefined>;
  const erroPrefixo = erros.order_request_prefix ?? erros.prefixo;

  function salvar(e: FormEvent) {
    e.preventDefault();
    // O backend lê `has('enable_order_request')`: o campo só vai quando marcado, como no form HTML.
    form.transform((d) => ({
      order_request_prefix: d.prefixo,
      ...(d.ativar_pedido ? { enable_order_request: 1 } : {}),
    }));
    form.post(GRAVAR, { preserveScroll: true });
  }

  return (
    <div className="flex flex-col">
      <CrmCabecalho aba="Configurações" />

      {/* Corpo = `.pb-body` do protótipo, o mesmo de Leads e Acompanhamentos. */}
      <div className="flex flex-col gap-3.5 px-6 pt-4 pb-7" data-contract="crm-corpo">
        <CrmCartao data-contract="crm-config" titulo="Configurações do CRM">
          <form onSubmit={salvar} className="flex flex-col gap-4">
            <div className="grid gap-4 sm:grid-cols-2">
              <div className="flex items-start gap-2">
                <Checkbox
                  id="ativar_pedido"
                  checked={form.data.ativar_pedido}
                  onCheckedChange={(v) => form.setData('ativar_pedido', v === true)}
                />
                <Label htmlFor="ativar_pedido" className="flex flex-col items-start gap-1">
                  <span>Ativar solicitação de pedido</span>
                  <span className="text-xs font-normal text-muted-foreground">
                    Se ativado, o usuário de contato pode fazer uma solicitação de pedido no portal.
                  </span>
                </Label>
              </div>
              <div className="flex flex-col gap-1">
                <Label htmlFor="prefixo">Prefixo da solicitação de pedido</Label>
                <Input
                  id="prefixo"
                  value={form.data.prefixo}
                  placeholder="SO-"
                  disabled={!form.data.ativar_pedido}
                  aria-invalid={erroPrefixo ? true : undefined}
                  aria-describedby="prefixo-ajuda"
                  onChange={(e) => form.setData('prefixo', e.target.value)}
                />
                {erroPrefixo ? (
                  <p id="prefixo-ajuda" role="alert" className="text-xs text-destructive">{erroPrefixo}</p>
                ) : (
                  <p id="prefixo-ajuda" className="text-xs text-muted-foreground">
                    {form.data.ativar_pedido
                      ? 'Vai na frente do número de cada pedido feito pelo portal.'
                      : 'Ligue a solicitação de pedido para escolher o prefixo.'}
                  </p>
                )}
              </div>
            </div>
            <div className="flex items-center justify-end gap-3">
              {form.recentlySuccessful ? (
                <span role="status" className="text-xs text-success">Configurações salvas.</span>
              ) : null}
              <Button type="submit" size="sm" disabled={form.processing}>
                {form.processing ? 'Salvando…' : 'Atualizar configurações'}
              </Button>
            </div>
          </form>
        </CrmCartao>
      </div>
    </div>
  );
}

ConfiguracoesIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
