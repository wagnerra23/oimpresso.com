// @docvault
//   tela: /ponto/intercorrencias/create
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-001
//   rules: R-PONT-001, R-PONT-004
//   adrs: arq/0001
//   tests: Modules/PontoWr2/Tests/Feature/IntercorrenciasCreateTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type KeyboardEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import {
  AlertTriangle,
  ArrowLeft,
  Loader2,
  Save,
  Sparkles,
  Zap,
} from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { cn } from '@/Lib/utils';

interface Colaborador {
  id: number;
  matricula: string | null;
  nome: string;
}

interface Tipo {
  value: string;
  label: string;
}

interface Props {
  colaboradores: Colaborador[];
  tipos: Tipo[];
  ai_enabled: boolean;
}

interface AIResult {
  success: boolean;
  data?: {
    tipo: string;
    dia_todo: boolean;
    prioridade: 'NORMAL' | 'URGENTE';
    impacta_apuracao: boolean;
    descontar_banco_horas: boolean;
    justificativa_formal: string;
    confianca: number;
    motivo: string;
  };
  error?: string;
  cached?: boolean;
}

export default function IntercorrenciasCreate({ colaboradores, tipos, ai_enabled }: Props) {
  const form = useForm({
    colaborador_config_id: '' as string | number,
    tipo: '',
    data: new Date().toISOString().slice(0, 10),
    dia_todo: false,
    intervalo_inicio: '',
    intervalo_fim: '',
    justificativa: '',
    prioridade: 'NORMAL' as 'NORMAL' | 'URGENTE',
    impacta_apuracao: false,
    descontar_banco_horas: false,
    // D-INTERC-ANEXO (UC-INTCRE-04): vai no multipart (forceFormData no submit).
    anexo: null as File | null,
  });

  const [descricaoLivre, setDescricaoLivre] = useState('');
  const [aiLoading, setAiLoading] = useState(false);
  const [aiLastResult, setAiLastResult] = useState<AIResult | null>(null);

  const handleAI = async () => {
    if (descricaoLivre.trim().length < 10) {
      toast.error('Digite pelo menos 10 caracteres.');
      return;
    }

    setAiLoading(true);
    setAiLastResult(null);
    try {
      const token =
        (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
      const res = await fetch('/ponto/intercorrencias-ai/classify', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': token,
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ descricao: descricaoLivre }),
      });
      const json: AIResult = await res.json();
      setAiLastResult(json);

      if (json.success && json.data) {
        // Aplica os campos sugeridos no form
        form.setData((prev) => ({
          ...prev,
          tipo: json.data!.tipo,
          dia_todo: json.data!.dia_todo,
          prioridade: json.data!.prioridade,
          impacta_apuracao: json.data!.impacta_apuracao,
          descontar_banco_horas: json.data!.descontar_banco_horas,
          justificativa: json.data!.justificativa_formal,
        }));

        const confiancaPct = Math.round(json.data.confianca * 100);
        toast.success(
          `IA preencheu o formulário (${confiancaPct}% de confiança)${json.cached ? ' · cache' : ''}`,
          { description: json.data.motivo },
        );
      } else {
        toast.error(json.error ?? 'Falha ao classificar.');
      }
    } catch (e: unknown) {
      const msg = e instanceof Error ? e.message : 'Erro desconhecido';
      toast.error(`Falha de rede: ${msg}`);
    } finally {
      setAiLoading(false);
    }
  };

  const submit = (e: FormEvent) => {
    e.preventDefault();
    form.post('/ponto/intercorrencias', {
      forceFormData: true,
      onSuccess: () => {
        toast.success('Intercorrência criada como rascunho.');
      },
      onError: (erros) => {
        toast.error('Verifique os campos do formulário.');
        // Foco no primeiro campo com erro — o operador não precisa caçar a mensagem.
        const primeiro = Object.keys(erros)[0];
        if (primeiro) document.getElementById(primeiro)?.focus();
      },
    });
  };

  // Ctrl/⌘+Enter na justificativa salva — o mesmo submit do botão.
  const atalhoSalvar = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && !form.processing) {
      e.preventDefault();
      e.currentTarget.form?.requestSubmit();
    }
  };

  return (
    <>
      {/* PageHeader canon, modo FOCO (form: sem abas, só Voltar) — skill pageheader-canon.
          O header antigo usava uma classe sem escopo no shell do Ponto:
          o título saía sem estilo nenhum, com o tamanho do texto do corpo. */}
      <PageHeader
        title="Nova intercorrência"
        suffix=" · Ocorrência"
        subtitle="Registre ausências, consultas médicas, esquecimentos de marcação e outras ocorrências."
        actions={
          <Button variant="outline" size="sm" asChild>
            <a href="/ponto/intercorrencias"><ArrowLeft size={14} className="mr-1.5" aria-hidden /> Voltar</a>
          </Button>
        }
      />
      <div className="mx-auto max-w-5xl p-6 space-y-6">

        {/* ================== Campo IA ================== */}
        <Card className="border-primary/40 bg-primary/5">
          <CardHeader className="pb-3">
            <CardTitle className="text-base flex items-center gap-2">
              <Sparkles size={16} className="text-primary" /> Descrever em texto livre
              {!ai_enabled && (
                <span className="ml-2 text-[10px] font-normal bg-muted text-muted-foreground px-2 py-0.5 rounded">
                  IA desligada no servidor
                </span>
              )}
            </CardTitle>
            <CardDescription className="text-xs">
              Digite como aconteceu em linguagem natural. A IA vai sugerir tipo, prioridade e
              reescrever a justificativa formalmente.
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-3">
            <Textarea
              value={descricaoLivre}
              onChange={(e) => setDescricaoLivre(e.target.value)}
              placeholder="Ex.: Saí mais cedo hoje porque tive consulta no dentista às 16h. Retornei às 17h30."
              rows={3}
              className="bg-background"
              disabled={!ai_enabled}
            />
            <div className="flex items-center justify-between gap-2">
              <p className="text-xs text-muted-foreground">
                {descricaoLivre.length}/2000 caracteres
                {!ai_enabled && ' · Configure AI_ENABLED + OPENAI_API_KEY no servidor'}
              </p>
              <Button
                type="button"
                onClick={handleAI}
                disabled={!ai_enabled || aiLoading || descricaoLivre.trim().length < 10}
                className="gap-2"
              >
                {aiLoading ? (
                  <>
                    <Loader2 size={14} className="animate-spin" /> Classificando…
                  </>
                ) : (
                  <>
                    <Zap size={14} /> Preencher com IA
                  </>
                )}
              </Button>
            </div>

            {aiLastResult && !aiLastResult.success && (
              <Alert variant="destructive">
                <AlertTriangle size={14} />
                <AlertTitle>IA retornou erro</AlertTitle>
                <AlertDescription>{aiLastResult.error}</AlertDescription>
              </Alert>
            )}

            {aiLastResult?.success && aiLastResult.data && (
              <Alert className="border-success/40 bg-success/5">
                <Sparkles size={14} className="text-success-fg" />
                <AlertTitle className="text-success-fg">
                  Classificado com {Math.round(aiLastResult.data.confianca * 100)}% de confiança
                  {aiLastResult.cached && ' (cache)'}
                </AlertTitle>
                <AlertDescription className="text-xs">{aiLastResult.data.motivo}</AlertDescription>
              </Alert>
            )}
          </CardContent>
        </Card>

        {/* ================== Form estruturado ================== */}
        <form onSubmit={submit} className="space-y-4">
          <Card data-contract="intercorrencias-dados-da-ocorrencia">
            <CardHeader>
              <CardTitle className="text-base">Dados da ocorrência</CardTitle>
              <CardDescription className="text-xs">
                Salvar cria um rascunho. Nada é aplicado na apuração até você submeter, no detalhe,
                e um aprovador decidir. A marcação original nunca é alterada.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <Field label="Colaborador" htmlFor="colaborador_config_id" error={form.errors.colaborador_config_id} required>
                  <Select
                    value={String(form.data.colaborador_config_id || '')}
                    onValueChange={(v) => form.setData('colaborador_config_id', v)}
                  >
                    <SelectTrigger id="colaborador_config_id">
                      <SelectValue placeholder="Selecione o colaborador" />
                    </SelectTrigger>
                    <SelectContent>
                      {colaboradores.length === 0 ? (
                        <div className="px-2 py-3 text-xs text-muted-foreground text-center">
                          Nenhum colaborador com controle de ponto ativo.
                        </div>
                      ) : (
                        colaboradores.map((c) => (
                          <SelectItem key={c.id} value={String(c.id)}>
                            {c.matricula ? `${c.matricula} — ` : ''}
                            {c.nome}
                          </SelectItem>
                        ))
                      )}
                    </SelectContent>
                  </Select>
                </Field>

                <Field label="Tipo" htmlFor="tipo" error={form.errors.tipo} required>
                  <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
                    <SelectTrigger id="tipo">
                      <SelectValue placeholder="Selecione o tipo" />
                    </SelectTrigger>
                    <SelectContent>
                      {tipos.map((t) => (
                        <SelectItem key={t.value} value={t.value}>
                          {t.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </Field>

                <Field label="Data" htmlFor="data" error={form.errors.data} required>
                  <Input
                    id="data"
                    type="date"
                    value={form.data.data}
                    max={new Date().toISOString().slice(0, 10)}
                    onChange={(e) => form.setData('data', e.target.value)}
                  />
                </Field>

                <Field label="Prioridade" htmlFor="prioridade" error={form.errors.prioridade}>
                  <Select
                    value={form.data.prioridade}
                    onValueChange={(v) => form.setData('prioridade', v as 'NORMAL' | 'URGENTE')}
                  >
                    <SelectTrigger id="prioridade">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="NORMAL">Normal</SelectItem>
                      <SelectItem value="URGENTE">Urgente</SelectItem>
                    </SelectContent>
                  </Select>
                </Field>
              </div>

              <Inline gap={2} align="center">
                <Checkbox
                  id="dia_todo"
                  checked={form.data.dia_todo}
                  onCheckedChange={(v) => form.setData('dia_todo', v === true)}
                />
                <Label htmlFor="dia_todo" className="text-sm cursor-pointer">
                  Dia inteiro (sem horário específico)
                </Label>
              </Inline>

              {!form.data.dia_todo && (
                <div className="grid grid-cols-2 gap-4">
                  <Field label="Início" htmlFor="intervalo_inicio" error={form.errors.intervalo_inicio}>
                    <Input
                      id="intervalo_inicio"
                      type="time"
                      value={form.data.intervalo_inicio}
                      onChange={(e) => form.setData('intervalo_inicio', e.target.value)}
                    />
                  </Field>
                  <Field label="Fim" htmlFor="intervalo_fim" error={form.errors.intervalo_fim}>
                    <Input
                      id="intervalo_fim"
                      type="time"
                      value={form.data.intervalo_fim}
                      onChange={(e) => form.setData('intervalo_fim', e.target.value)}
                    />
                  </Field>
                </div>
              )}

              <Field label="Justificativa" htmlFor="justificativa" error={form.errors.justificativa} required>
                <Textarea
                  id="justificativa"
                  aria-required="true"
                  aria-describedby="justificativa-contador"
                  onKeyDown={atalhoSalvar}
                  value={form.data.justificativa}
                  onChange={(e) => form.setData('justificativa', e.target.value)}
                  placeholder="Justificativa formal para o RH (mínimo 10 caracteres)"
                  rows={4}
                />
                <p id="justificativa-contador" className="text-xs text-muted-foreground mt-1">
                  {form.data.justificativa.length}/2000 · mínimo 10 · Ctrl+Enter salva
                </p>
              </Field>

              {/* Rótulo e formatos do protótipo (ponto-telas.jsx, form de nova intercorrência).
                  Atestado é dado de saúde (LGPD Art. 11): o arquivo vai para disco privado e só
                  quem aprova baixa — UC-INTCRE-04. */}
              <Field label="Anexo (PDF, JPG, PNG — máx 5 MB)" htmlFor="anexo" error={form.errors.anexo}>
                <Input
                  id="anexo"
                  type="file"
                  accept=".pdf,.jpg,.jpeg,.png"
                  onChange={(e) => form.setData('anexo', e.target.files?.[0] ?? null)}
                />
              </Field>

              {/* Checkbox do DS no lugar do input nativo (mesmo dos campos do Edit). */}
              <Stack gap={2} className="pt-2">
                <Inline gap={2} align="center">
                  <Checkbox
                    id="impacta_apuracao"
                    checked={form.data.impacta_apuracao}
                    onCheckedChange={(v) => form.setData('impacta_apuracao', v === true)}
                  />
                  <Label htmlFor="impacta_apuracao" className="text-sm font-normal cursor-pointer">
                    Impacta apuração (abona ausência)
                  </Label>
                </Inline>
                <Inline gap={2} align="center">
                  <Checkbox
                    id="descontar_banco_horas"
                    checked={form.data.descontar_banco_horas}
                    onCheckedChange={(v) => form.setData('descontar_banco_horas', v === true)}
                  />
                  <Label htmlFor="descontar_banco_horas" className="text-sm font-normal cursor-pointer">
                    Descontar do banco de horas
                  </Label>
                </Inline>
              </Stack>
            </CardContent>
          </Card>

          <div className="flex justify-end gap-2">
            <Button
              type="button"
              variant="outline"
              onClick={() => router.visit('/ponto/intercorrencias')}
              disabled={form.processing}
            >
              Cancelar
            </Button>
            <Button type="submit" disabled={form.processing} className="gap-1.5">
              {form.processing ? (
                <Loader2 size={14} className="animate-spin" />
              ) : (
                <Save size={14} />
              )}
              Salvar como rascunho
            </Button>
          </div>
        </form>
      </div>
    </>
  );
}

IntercorrenciasCreate.layout = (page: ReactNode) => (
  <AppShellV2 title="Nova Intercorrência" breadcrumbItems={[
    { label: 'Ponto WR2' },
    { label: 'Intercorrências', href: '/ponto/intercorrencias' },
    { label: 'Nova' },
  ]}>
    {page}
  </AppShellV2>
);

// ============================================================================
// Helper: Field com label + erro
// ============================================================================

// `htmlFor` NÃO é opcional por acidente: sem ele o <Label> deste wrapper não se associa a
// controle nenhum, e o axe acusa CRITICAL em TODO campo que passe por aqui — foi a origem
// das 6 violações desta tela (3 `button-name` nos SelectTrigger + 3 `label` nos input
// date/time). O id não pode ser injetado por cloneElement: no caso do Select o filho é o
// <Select> (Radix Root), e quem precisa do id é o <SelectTrigger> lá dentro. Então a
// associação é explícita no call site — o mesmo padrão que Relatorios/Index.tsx:161-163 e
// Importacoes/Create.tsx:81-83 já usam. É só atributo: zero pixel, baseline intacta.
function Field({
  label,
  htmlFor,
  error,
  required,
  children,
}: {
  label: string;
  htmlFor: string;
  error?: string;
  required?: boolean;
  children: React.ReactNode;
}) {
  return (
    <div className="space-y-1.5">
      <Label htmlFor={htmlFor} className={cn(required && "after:content-['*'] after:text-destructive after:ml-0.5")}>
        {label}
      </Label>
      {children}
      {error && <p role="alert" className="text-xs text-destructive">{error}</p>}
    </div>
  );
}
