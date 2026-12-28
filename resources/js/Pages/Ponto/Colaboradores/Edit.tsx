// @docvault
//   tela: /ponto/colaboradores/edit
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-004
//   rules: R-PONT-001, R-PONT-003
//   adrs: arq/0002
//   tests: Modules/PontoWr2/Tests/Feature/ColaboradoresEditTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Head, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { ArrowLeft, Save } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';

interface Colab {
  id: number;
  matricula: string | null;
  cpf: string | null;
  pis: string | null;
  nome: string;
  email: string | null;
  controla_ponto: boolean;
  usa_banco_horas: boolean;
  admissao: string | null;
  desligamento: string | null;
  escala_atual_id: number | null;
  /** Primeiro dia de trabalho na 12x36: é dele que se contam os dias de trabalho e de folga. */
  escala_inicio?: string | null;
}

interface Props {
  colaborador: Colab;
  /** `permite_banco_horas` vem da escala (ponto_escalas) — ausente = payload antigo, não trava. */
  escalas: Array<{ id: number; nome: string; tipo: string; permite_banco_horas?: boolean }>;
}

export default function ColaboradorEdit({ colaborador, escalas }: Props) {
  const form = useForm({
    matricula:        colaborador.matricula ?? '',
    cpf:              colaborador.cpf ?? '',
    pis:              colaborador.pis ?? '',
    escala_atual_id:  colaborador.escala_atual_id ?? null,
    escala_inicio:    colaborador.escala_inicio ?? '',
    controla_ponto:   colaborador.controla_ponto,
    usa_banco_horas:  colaborador.usa_banco_horas,
    admissao:         colaborador.admissao ?? '',
    desligamento:     colaborador.desligamento ?? '',
  });

  // A chave "Usa banco de horas" depende da ESCALA: sem escala, ou com escala que não tem banco de
  // horas, ela trava para LIGAR. Se já estiver ligada, segue destravada para poder desligar — a tela
  // não muda o valor sozinha nem cria regra no servidor; só deixa a dependência visível.
  const escalaEscolhida = escalas.find((e) => e.id === form.data.escala_atual_id) ?? null;
  const escalaPermiteBh = escalaEscolhida ? escalaEscolhida.permite_banco_horas !== false : false;
  const bhTravado = !escalaPermiteBh && !form.data.usa_banco_horas;
  const motivoBh = escalaEscolhida
    ? `A escala ${escalaEscolhida.nome} não tem banco de horas. Escolha uma escala com banco de horas para ligar.`
    : 'Escolha uma escala com banco de horas para ligar.';

  const submit = (e: FormEvent) => {
    e.preventDefault();
    form.put(`/ponto/colaboradores/${colaborador.id}`, {
      onSuccess: () => toast.success('Configuração atualizada.'),
      onError:   () => toast.error('Verifique os campos.'),
    });
  };

  return (
    <>
      <Head title={`Config ${colaborador.nome}`} />
      {/* PageHeader canon, modo FOCO (form: sem abas, só Voltar) — skill pageheader-canon.
          O header antigo usava uma classe sem escopo no shell do Ponto:
          o título saía sem estilo nenhum, com o tamanho do texto do corpo. */}
      <PageHeader
        title="Configuração de ponto"
        suffix={` · ${colaborador.nome}`}
        subtitle={colaborador.email ?? 'Sem e-mail cadastrado no RH'}
        actions={
          <Button variant="outline" size="sm" asChild>
            <a href="/ponto/colaboradores"><ArrowLeft size={14} className="mr-1.5" aria-hidden /> Voltar</a>
          </Button>
        }
      />
      <div className="mx-auto max-w-3xl p-6 space-y-4">

        <form onSubmit={submit}>
          <Card data-contract="colaboradorform-configuracao-de-ponto">
            <CardHeader>
              <CardTitle className="text-base">Identificação</CardTitle>
              <CardDescription className="text-xs">
                Nome e email vêm do HRM (UltimatePOS). Aqui só os campos específicos de ponto.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                  <Label htmlFor="matricula">Matrícula</Label>
                  <Input id="matricula" value={form.data.matricula} onChange={(e) => form.setData('matricula', e.target.value)} maxLength={30} />
                </div>
                <div>
                  <Label htmlFor="cpf">CPF</Label>
                  <Input id="cpf" value={form.data.cpf} onChange={(e) => form.setData('cpf', e.target.value)} maxLength={14} />
                </div>
                <div>
                  <Label htmlFor="pis">PIS</Label>
                  <Input id="pis" value={form.data.pis} onChange={(e) => form.setData('pis', e.target.value)} maxLength={14} />
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                  <Label htmlFor="admissao">Admissão *</Label>
                  <Input id="admissao" type="date" value={form.data.admissao} onChange={(e) => form.setData('admissao', e.target.value)} />
                  {form.errors.admissao && <p className="text-xs text-destructive mt-1">{form.errors.admissao}</p>}
                </div>
                <div>
                  <Label htmlFor="desligamento">Desligamento</Label>
                  <Input id="desligamento" type="date" value={form.data.desligamento ?? ''} onChange={(e) => form.setData('desligamento', e.target.value)} />
                </div>
                <div>
                  <Label htmlFor="escala">Escala</Label>
                  <Select value={String(form.data.escala_atual_id ?? '')} onValueChange={(v) => form.setData('escala_atual_id', v ? parseInt(v, 10) : null)}>
                    <SelectTrigger id="escala"><SelectValue placeholder="— sem escala —" /></SelectTrigger>
                    <SelectContent>
                      {escalas.map((e) => (
                        <SelectItem key={e.id} value={String(e.id)}>
                          {e.nome} ({e.tipo}){e.permite_banco_horas === false ? ' · sem banco de horas' : ''}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
                {escalaEscolhida?.tipo === 'ESCALA_12X36' && (
                  <div>
                    <Label htmlFor="escala_inicio">Primeiro dia na 12x36</Label>
                    <Input id="escala_inicio" type="date" value={form.data.escala_inicio ?? ''} onChange={(e) => form.setData('escala_inicio', e.target.value)} aria-describedby="escala_inicio-ajuda" />
                    <p id="escala_inicio-ajuda" className="text-xs text-muted-foreground mt-1">Um dia em que trabalhou. A folga e a falta são contadas a partir dele.</p>
                    {form.errors.escala_inicio && <p className="text-xs text-destructive mt-1">{form.errors.escala_inicio}</p>}
                  </div>
                )}
              </div>

              <div className="flex flex-col gap-3 pt-2 border-t border-border">
                {/* Rótulo associado ao Switch por htmlFor/id + descrição por aria-describedby
                    (antes: <label> envolvendo um botão Radix, que o leitor de tela não liga). */}
                <div className="flex items-center justify-between gap-3">
                  <div>
                    <Label htmlFor="controla_ponto" className="text-sm font-medium cursor-pointer">Controla ponto</Label>
                    <p id="controla_ponto-ajuda" className="text-xs text-muted-foreground">Colaborador bate ponto e participa da apuração CLT</p>
                  </div>
                  <Switch id="controla_ponto" aria-describedby="controla_ponto-ajuda" checked={form.data.controla_ponto} onCheckedChange={(v) => form.setData('controla_ponto', v)} />
                </div>
                <div className="flex items-center justify-between gap-3">
                  <div>
                    <Label htmlFor="usa_banco_horas" className="text-sm font-medium cursor-pointer">Usa banco de horas</Label>
                    <p id="usa_banco_horas-ajuda" className="text-xs text-muted-foreground">A hora extra e os débitos vão para o saldo do banco de horas. Exige escala com banco de horas ativo.</p>
                    {!escalaPermiteBh && (
                      <p id="usa_banco_horas-motivo" role="status" className="text-xs text-warning">
                        {form.data.usa_banco_horas
                          ? `${escalaEscolhida ? `A escala ${escalaEscolhida.nome} não tem banco de horas` : 'Sem escala com banco de horas'}: desligue a chave ou troque a escala.`
                          : motivoBh}
                      </p>
                    )}
                  </div>
                  <Switch
                    id="usa_banco_horas"
                    aria-describedby={escalaPermiteBh ? 'usa_banco_horas-ajuda' : 'usa_banco_horas-ajuda usa_banco_horas-motivo'}
                    checked={form.data.usa_banco_horas}
                    disabled={bhTravado}
                    onCheckedChange={(v) => form.setData('usa_banco_horas', v)}
                  />
                </div>
              </div>
            </CardContent>
          </Card>

          <div className="flex justify-end gap-2 mt-4">
            <Button type="button" variant="outline" asChild>
              <a href="/ponto/colaboradores">Cancelar</a>
            </Button>
            <Button type="submit" disabled={form.processing} className="gap-1.5">
              <Save size={14} />
              {form.processing ? 'Salvando…' : 'Salvar configuração'}
            </Button>
          </div>
        </form>
      </div>
    </>
  );
}

ColaboradorEdit.layout = (page: ReactNode) => (
  <AppShellV2 breadcrumbItems={[
    { label: 'Ponto WR2' },
    { label: 'Colaboradores', href: '/ponto/colaboradores' },
  ]}>
    {page}
  </AppShellV2>
);
