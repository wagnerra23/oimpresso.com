// Formulário único da Base de conhecimento (Novo e Editar livro/seção/artigo). Antes os dois
// arquivos repetiam os mesmos campos à mão (gap do scorecard de Knowledge/Edit). Aqui ficam o
// cabeçalho canon em modo FOCO, os campos, o seletor de acesso com busca, Ctrl+S e o aviso ao
// sair com texto digitado. O envio (POST ou PUT) e a rota continuam na tela.

import { Link } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, BookOpen, FileText, FolderOpen, Save } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { FieldError, RequiredMark } from '@/Components/ui/field-state';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import SeletorUsuarios, { type OpcaoUsuario } from './SeletorUsuarios';
import { rotuloAtalhoSalvar, useAtalhoSalvar, useAvisoAlteracoes } from './formulario';

import { type TipoKb, rotuloTipoKb } from './kb';

export type { TipoKb };

const iconeTipoKb = (t: TipoKb) => {
  if (t === 'knowledge_base') return <BookOpen size={18} aria-hidden />;
  if (t === 'section') return <FolderOpen size={18} aria-hidden />;
  return <FileText size={18} aria-hidden />;
};

export interface CamposKb {
  title: string;
  content: string;
  share_with: string;
  user_ids: number[];
}

interface FormKb {
  data: CamposKb;
  errors: Partial<Record<string, string>>;
  processing: boolean;
  isDirty: boolean;
  setData: <K extends keyof CamposKb>(k: K, v: CamposKb[K]) => void;
}

interface Props {
  form: FormKb;
  tipo: TipoKb;
  titulo: string;
  subtitulo?: ReactNode;
  voltarHref: string;
  usuarios: OpcaoUsuario[];
  autoFocus?: boolean;
  textoSalvar: string;
  enviar: () => void;
}

export default function KbFormulario({ form, tipo, titulo, subtitulo, voltarHref, usuarios, autoFocus, textoSalvar, enviar }: Props) {
  useAvisoAlteracoes(form.isDirty);
  const atalho = rotuloAtalhoSalvar();
  const tituloVazio = !form.data.title.trim();

  const salvar = () => {
    if (form.processing) return;
    if (tituloVazio) {
      document.getElementById('kb-title')?.focus();
      return;
    }
    enviar();
  };
  useAtalhoSalvar(salvar);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    salvar();
  };

  return (
    <>
      <PageHeader
        leading={iconeTipoKb(tipo)}
        title={titulo}
        subtitle={subtitulo}
        actions={
          <Button variant="outline" size="sm" asChild>
            <Link href={voltarHref}>
              <ArrowLeft size={14} aria-hidden /> Voltar
            </Link>
          </Button>
        }
      />

      <Card className="mx-auto w-full max-w-3xl">
        <CardContent className="pt-6">
          <form onSubmit={submit} noValidate>
            <Stack gap={4}>
              <Stack gap={1}>
                <Label htmlFor="kb-title">
                  Título <RequiredMark />
                </Label>
                <Input
                  id="kb-title"
                  value={form.data.title}
                  onChange={(e) => form.setData('title', e.target.value)}
                  required
                  aria-required
                  autoFocus={autoFocus}
                  aria-invalid={form.errors.title ? true : undefined}
                  aria-describedby="kb-title-erro"
                  placeholder={`Nome do ${rotuloTipoKb(tipo).toLowerCase()}`}
                />
                <FieldError id="kb-title-erro">{form.errors.title}</FieldError>
              </Stack>

              <Stack gap={1}>
                <Label htmlFor="kb-content">Conteúdo</Label>
                <Textarea
                  id="kb-content"
                  rows={12}
                  value={form.data.content}
                  onChange={(e) => form.setData('content', e.target.value)}
                  placeholder="Escreva o texto. Aceita HTML simples: <b>negrito</b>, <ul><li>listas</li></ul>, <a href>links</a>."
                  aria-describedby="kb-content-ajuda"
                  aria-invalid={form.errors.content ? true : undefined}
                />
                {form.errors.content ? (
                  <FieldError id="kb-content-ajuda">{form.errors.content}</FieldError>
                ) : (
                  <p id="kb-content-ajuda" className="text-xs text-muted-foreground">
                    Aceita HTML simples. Scripts e atributos perigosos são removidos ao exibir.
                  </p>
                )}
              </Stack>

              {tipo === 'knowledge_base' && (
                <>
                  <Stack gap={1}>
                    <Label htmlFor="kb-share">Quem pode ler</Label>
                    <Select value={form.data.share_with} onValueChange={(v) => form.setData('share_with', v)}>
                      <SelectTrigger id="kb-share">
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="public">Todos da empresa</SelectItem>
                        <SelectItem value="only_with">Só os usuários que eu escolher</SelectItem>
                      </SelectContent>
                    </Select>
                  </Stack>

                  {form.data.share_with === 'only_with' &&
                    (usuarios.length > 0 ? (
                      <SeletorUsuarios
                        rotulo="Usuários com acesso"
                        usuarios={usuarios}
                        selecionados={form.data.user_ids}
                        onChange={(ids) => form.setData('user_ids', ids)}
                        vazio="Ninguém marcado ainda — marque quem pode ler este livro."
                        erro={form.errors.user_ids}
                      />
                    ) : (
                      <p className="text-xs text-muted-foreground">
                        Não há outros usuários na empresa para escolher. Cadastre em Usuários e volte aqui.
                      </p>
                    ))}
                </>
              )}

              <Inline justify="end" gap={2} wrap className="pt-2">
                {form.isDirty && (
                  <span role="status" className="mr-auto text-xs text-muted-foreground">
                    alterações não salvas
                  </span>
                )}
                <Button type="button" variant="outline" asChild>
                  <Link href={voltarHref}>Cancelar</Link>
                </Button>
                <Button
                  type="submit"
                  disabled={form.processing || tituloVazio}
                  className="gap-1.5"
                  aria-keyshortcuts="Control+S Meta+S"
                  title={tituloVazio ? 'Preencha o título para salvar' : `Salvar (${atalho})`}
                >
                  <Save size={14} aria-hidden /> {form.processing ? 'Salvando…' : textoSalvar}
                  <kbd className="ml-1 hidden rounded border border-current/30 px-1 text-[10px] opacity-70 sm:inline">{atalho}</kbd>
                </Button>
              </Inline>
              {tituloVazio && (
                <p className="text-right text-xs text-muted-foreground">Preencha o título para salvar.</p>
              )}
            </Stack>
          </form>
        </CardContent>
      </Card>
    </>
  );
}
