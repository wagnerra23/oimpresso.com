/**
 * FinOcrBoletoSheet — Onda 23 (2026-05-20) US-FIN-029
 * -----------------------------------------------------
 * KILLER feature vs Conta Azul: Eliana cola foto/PDF do boleto recebido →
 * sistema extrai linha digitável + valor + vencimento + beneficiário
 * automaticamente, pré-preenche form Novo Título (a pagar).
 *
 * Fluxo UI:
 *   1. Upload (PNG, JPG ou PDF, até 5MB; o PDF com texto é lido no servidor, sem IA)
 *   2. Spinner OCR (~3-5s)
 *   3. Preview campos extraídos (editáveis pra correção)
 *   4. CTA "Cadastrar título" → POST /financeiro/unificado (store) com pré-preenchimento
 *
 * Backend: POST /financeiro/unificado/ocr-boleto retorna {success, extracted: {...}}.
 */
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { AlertCircle, Check, Loader2, ScanLine } from 'lucide-react';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/Components/ui/sheet';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid, Inline, Stack } from '@/Components/layout';
import { FinCampo } from './FinCampo';

interface OcrExtracted {
  linha_digitavel: string;
  codigo_barras: string | null;
  valor: number | null;
  vencimento: string | null;
  beneficiario_nome: string | null;
  beneficiario_cnpj_masked: string | null;
  beneficiario_cnpj: string | null;
  pagador_nome: string | null;
  confidence: number | null;
  avisos?: string[];
}

interface Props {
  open: boolean;
  onClose: () => void;
}

const brl = (v: number | null) =>
  v != null
    ? new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v)
    : '—';

export function FinOcrBoletoSheet({ open, onClose }: Props) {
  const [phase, setPhase] = useState<'upload' | 'processing' | 'preview' | 'submitting'>('upload');
  const [error, setError] = useState<string | null>(null);
  const [extracted, setExtracted] = useState<OcrExtracted | null>(null);
  // Custo da leitura (US$) segue chegando do servidor, mas não é mostrado: é jargão para quem lança a conta.
  const [, setCostUsd] = useState<number>(0);
  const [fromCache, setFromCache] = useState<boolean>(false);

  // Campos editáveis pós-OCR.
  const [editValor, setEditValor] = useState('');
  const [editVencimento, setEditVencimento] = useState('');
  const [editContraparte, setEditContraparte] = useState('');
  const [editDescricao, setEditDescricao] = useState('');

  const reset = () => {
    setPhase('upload');
    setError(null);
    setExtracted(null);
    setEditValor('');
    setEditVencimento('');
    setEditContraparte('');
    setEditDescricao('');
  };

  const handleClose = () => {
    reset();
    onClose();
  };

  const onFileChange = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    if (file.size > 5 * 1024 * 1024) {
      setError('Arquivo muito grande (limite 5MB).');
      return;
    }

    setPhase('processing');
    setError(null);

    const formData = new FormData();
    formData.append('arquivo', file);

    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null;
      const resp = await fetch('/financeiro/unificado/ocr-boleto', {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrfMeta?.content ?? '',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });

      const data = await resp.json();

      if (!resp.ok || !data.success) {
        setError(data.error ?? `Falha (HTTP ${resp.status}).`);
        setPhase('upload');
        return;
      }

      setExtracted(data.extracted);
      setCostUsd(data.cost_usd ?? 0);
      setFromCache(data.from_cache ?? false);
      setEditValor(data.extracted.valor != null ? data.extracted.valor.toFixed(2).replace('.', ',') : '');
      setEditVencimento(data.extracted.vencimento ?? '');
      setEditContraparte(data.extracted.beneficiario_nome ?? '');
      setEditDescricao('');
      setPhase('preview');
    } catch (err) {
      setError(`Falha de rede: ${(err as Error).message ?? err}`);
      setPhase('upload');
    }
  };

  const handleSubmit = () => {
    if (!extracted) return;

    setPhase('submitting');

    // Os mesmos campos da "Nova conta a pagar": com outros nomes o servidor recusava, e a conta nunca era criada.
    const payload = {
      tipo: 'pagar',
      cliente_descricao: editContraparte || extracted.beneficiario_nome || 'Boleto',
      valor_total: editValor,
      vencimento: editVencimento,
      forma_pagamento: 'boleto',
      observacoes: [editDescricao, `Linha digitável: ${extracted.linha_digitavel}`].filter(Boolean).join('\n'),
    };

    router.post('/financeiro/unificado', payload, {
      preserveScroll: true,
      onSuccess: () => {
        handleClose();
      },
      onError: (errors) => {
        const msg = Object.values(errors).flat().join(' · ') || 'Erro ao cadastrar título.';
        setError(msg);
        setPhase('preview');
      },
    });
  };

  return (
    <Sheet open={open} onOpenChange={(o) => !o && handleClose()}>
      <SheetContent side="right" className="w-full gap-0 p-0 sm:max-w-lg" data-contract="ocr-boleto">
        {/* QA 2026-12-10: mesmo cabeçalho das outras gavetas de título (SheetHeader do DS +
            SheetDescription ligada ao diálogo). Saíram o emoji do título e o nome do
            fornecedor de IA — a Eliana precisa saber o que a tela faz, não com quê. */}
        <SheetHeader className="border-b border-border px-5 pt-5 pb-3 pr-12">
          <SheetTitle className="m-0 inline-flex items-center gap-2 text-base">
            <ScanLine size={16} aria-hidden className="text-primary" />
            Ler boleto
          </SheetTitle>
          <SheetDescription className="text-[12px] leading-relaxed">
            Envie a foto ou o PDF do boleto, ou da conta de luz, água ou telefone. O sistema lê a linha digitável, o valor, o
            vencimento e o beneficiário; você confere antes de criar a conta a pagar.
          </SheetDescription>
        </SheetHeader>

        <Stack gap={5} className="flex-1 overflow-y-auto p-5 text-[13px]">
          {error && (
            <Alert variant="destructive">
              <AlertCircle aria-hidden />
              <AlertDescription>{error}</AlertDescription>
            </Alert>
          )}

          {phase === 'upload' && (
            <Stack gap={3}>
              <Label htmlFor="ocr-arquivo" className="cw-label">
                Foto ou PDF do boleto (até 5 MB)
              </Label>
              <Input
                id="ocr-arquivo"
                type="file"
                accept=".png,.jpg,.jpeg,.pdf,image/png,image/jpeg,application/pdf"
                onChange={onFileChange}
                aria-describedby="ocr-arquivo-dica"
                className="h-auto cursor-pointer py-1.5"
              />
              <p id="ocr-arquivo-dica" className="m-0 border-t border-border pt-3 text-[12px] leading-relaxed text-muted-foreground">
                Dica: foto de frente, nítida e sem cortar as bordas. O PDF que veio por e-mail é o mais certo.
              </p>
            </Stack>
          )}

          {phase === 'processing' && (
            <Stack gap={2} align="center" role="status" aria-live="polite" className="py-12 text-center">
              <Loader2 className="size-8 animate-spin text-primary" aria-hidden />
              <p className="m-0 text-[14px] font-medium text-foreground">Lendo o boleto…</p>
              <p className="m-0 text-[12px] text-muted-foreground">Leva uns 3 a 5 segundos.</p>
            </Stack>
          )}

          {phase === 'preview' && extracted && (
            <Stack gap={4}>
              <p role="status" className="m-0 rounded-md border border-success/20 bg-success-soft px-3 py-2 text-[12px] text-success-fg">
                <Check className="mr-1 inline size-3.5 align-[-2px]" aria-hidden />
                Boleto lido. Confira os campos antes de criar a conta.
                {extracted.confidence != null && (
                  <span className="ml-1 opacity-80">Certeza da leitura: {Math.round(extracted.confidence * 100)}%.</span>
                )}
                {fromCache && <span className="ml-1 opacity-80">Este arquivo já tinha sido lido antes.</span>}
              </p>

              {(extracted.avisos ?? []).map((aviso) => (
                <Alert key={aviso}><AlertCircle aria-hidden /><AlertDescription>{aviso}</AlertDescription></Alert>
              ))}

              <Stack gap={1}>
                <span id="ocr-linha-rotulo" className="cw-label">Linha digitável</span>
                <p aria-labelledby="ocr-linha-rotulo" className="m-0 break-all rounded-md border border-border bg-muted px-2 py-1 font-mono text-[12px] text-foreground">
                  {extracted.linha_digitavel}
                </p>
              </Stack>

              <Grid cols={2} gap={3}>
                <FinCampo
                  id="ocr-valor"
                  label="Valor (R$)"
                  hint={extracted.valor != null ? `Lido no boleto: ${brl(extracted.valor)}` : undefined}
                >
                  <Input
                    id="ocr-valor"
                    type="text"
                    inputMode="decimal"
                    value={editValor}
                    onChange={(e) => setEditValor(e.target.value)}
                    placeholder="0,00"
                  />
                </FinCampo>

                <FinCampo id="ocr-venc" label="Vencimento">
                  <Input
                    id="ocr-venc"
                    type="date"
                    value={editVencimento}
                    onChange={(e) => setEditVencimento(e.target.value)}
                  />
                </FinCampo>
              </Grid>

              <FinCampo
                id="ocr-benef"
                label="Beneficiário"
                hint={extracted.beneficiario_cnpj_masked ? <>CNPJ: <span className="font-mono">{extracted.beneficiario_cnpj_masked}</span></> : undefined}
              >
                <Input
                  id="ocr-benef"
                  type="text"
                  value={editContraparte}
                  onChange={(e) => setEditContraparte(e.target.value)}
                  placeholder="Nome do beneficiário"
                />
              </FinCampo>

              <FinCampo id="ocr-desc" label="Observação">
                <Input
                  id="ocr-desc"
                  type="text"
                  value={editDescricao}
                  onChange={(e) => setEditDescricao(e.target.value)}
                />
              </FinCampo>
            </Stack>
          )}

          {phase === 'submitting' && (
            <Stack gap={2} align="center" role="status" aria-live="polite" className="py-12 text-center">
              <Loader2 className="size-8 animate-spin text-primary" aria-hidden />
              <p className="m-0 text-[14px] font-medium text-foreground">Criando a conta a pagar…</p>
            </Stack>
          )}
        </Stack>

        {phase === 'preview' && extracted && (
          <Inline gap={2} justify="end" className="border-t border-border px-5 py-3">
            <Button type="button" variant="outline" onClick={reset}>
              Enviar outra foto
            </Button>
            <Button type="button" onClick={handleSubmit}>
              Criar conta a pagar
            </Button>
          </Inline>
        )}
      </SheetContent>
    </Sheet>
  );
}
