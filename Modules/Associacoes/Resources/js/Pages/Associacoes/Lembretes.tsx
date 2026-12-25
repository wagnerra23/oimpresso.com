// @memcofre
//   tela: /associacoes/mensalidades/lembretes
//   module: Associacoes
//   stories: US-ASSOC-024 (UC-ASSOCL-00..02)
//   permissao: associacoes.access · salvar exige associacoes.editar
//
// Lembretes automáticos (ADR 0470 · canvas AssocLembretes): para cada lembrete, ligado ou não, o
// canal e o texto. Só a CONFIGURAÇÃO é gravada neste lote: o envio ainda não está ligado, e a tela
// diz isso (sem prometer mensagem enviada).
import AppShellV2 from '@/Layouts/AppShellV2';
import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { Inline, Stack, Text } from '@/Components/layout';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import AssociacaoHeader from './_components/AssociacaoHeader';
import { trilhaAssociacao } from './_components/trilhaAssociacao';
import { VazioSemPermissao } from './_components/VaziosDaGestao';

interface Lembrete { chave: string; rotulo: string; ativo: boolean; canal: string; modelo: string }
interface Props { pode_editar: boolean; canais: string[]; lembretes: Lembrete[]; envio_ligado: boolean }

const ROTULO_CANAL: Record<string, string> = { whatsapp: 'WhatsApp', email: 'E-mail' };

function CartaoLembrete({ l, podeEditar, canais }: { l: Lembrete; podeEditar: boolean; canais: string[] }) {
  const form = useForm({ ativo: l.ativo, canal: l.canal, modelo: l.modelo });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/associacoes/mensalidades/lembretes/${l.chave}`, { preserveScroll: true });
  };
  return (
    <Card className="p-3 sm:p-4" data-contract={`lembrete-${l.chave}`} role="region" aria-labelledby={`lemb-${l.chave}-titulo`}>
      <form onSubmit={enviar}>
        <Stack gap={3}>
          <Inline justify="between" gap={3} wrap>
            <Stack gap={0} className="min-w-0">
              <Text weight="semibold" id={`lemb-${l.chave}-titulo`}>{l.rotulo}</Text>
              <Text size="xs" tone="muted" id={`lemb-${l.chave}-dica`}>Use {'{nome}'}, {'{valor}'}, {'{vencimento}'} e {'{associacao}'} no texto.</Text>
            </Stack>
            <Inline gap={2} className="min-h-11 sm:min-h-0">
              <Label htmlFor={`lemb-${l.chave}-ativo`}>{form.data.ativo ? 'Ligado' : 'Desligado'}</Label>
              <Switch id={`lemb-${l.chave}-ativo`} checked={form.data.ativo} disabled={!podeEditar} onCheckedChange={(v) => form.setData('ativo', v)} />
            </Inline>
          </Inline>
          <Segmented aria-label={`Canal do lembrete: ${l.rotulo}`} value={form.data.canal} onValueChange={(v) => podeEditar && form.setData('canal', v)} options={canais.map((c) => ({ value: c, label: ROTULO_CANAL[c] ?? c, disabled: !podeEditar }))} />
          <Stack gap={1}>
            <Label htmlFor={`lemb-${l.chave}-modelo`}>Texto</Label>
            <Textarea id={`lemb-${l.chave}-modelo`} aria-describedby={form.errors.modelo ? `lemb-${l.chave}-dica lemb-${l.chave}-erro` : `lemb-${l.chave}-dica`} aria-invalid={form.errors.modelo ? true : undefined} rows={3} value={form.data.modelo} disabled={!podeEditar} onChange={(e) => form.setData('modelo', e.target.value)} />
            {form.errors.modelo && <Text size="xs" tone="destructive" id={`lemb-${l.chave}-erro`} role="alert">{form.errors.modelo}</Text>}
          </Stack>
          {podeEditar && (
            <Inline justify="end" gap={3} wrap>
              <Text size="xs" tone="muted" role="status" aria-live="polite">{form.recentlySuccessful ? 'Salvo.' : form.isDirty ? 'Alteração não salva.' : ''}</Text>
              <Button type="submit" size="sm" className="min-h-11 sm:min-h-0" disabled={form.processing || !form.isDirty}>{form.processing ? 'Salvando…' : 'Salvar'}</Button>
            </Inline>
          )}
        </Stack>
      </form>
    </Card>
  );
}

export default function Lembretes({ pode_editar, canais, lembretes, envio_ligado }: Props) {
  return (
    <div data-screen-label="Associação · Lembretes">

      <div data-contract="cabecalho">
        <AssociacaoHeader active="mensalidades" title="Lembretes automáticos" subtitle="Quando e como o associado é lembrado da mensalidade e das assembleias" />
      </div>
      {/* US-ASSOC-032 (canvas AssocVazios · sem permissão): os lembretes são configuração da diretoria. */}
      {!pode_editar ? <VazioSemPermissao descricao="Os lembretes são configurados pela diretoria. Peça à presidente para liberar o acesso em Configurações › Usuários." /> : (
      <Stack gap={4} className="p-3 sm:p-4">
        {!envio_ligado && (
          <Alert data-contract="aviso-envio">
            <AlertTitle>O envio ainda não está ligado</AlertTitle>
            <AlertDescription>A configuração fica salva. As mensagens começam a sair quando o canal de envio da associação for ligado.</AlertDescription>
          </Alert>
        )}
        {lembretes.map((l) => <CartaoLembrete key={l.chave} l={l} podeEditar={pode_editar} canais={canais} />)}
      </Stack>
      )}
    </div>
  );
}

Lembretes.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaAssociacao('Mensalidades', '/associacoes/mensalidades', 'Lembretes')}>{page}</AppShellV2>;