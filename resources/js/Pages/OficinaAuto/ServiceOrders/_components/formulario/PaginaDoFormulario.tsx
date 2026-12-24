// Moldura da Nova OS e da edição: a página do módulo com as abas, o formulário em grupos e o rodapé fixo.
// Era uma gaveta sobre a tela vazia; o protótipo aprovado põe o formulário dentro do módulo.
import { useEffect, useRef, type ReactNode, type RefObject } from 'react';
import { Box, Inline, Stack } from '@/Components/layout';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { ResumoDeErros } from '@/Components/shared/ResumoDeErros';
import { Button } from '@/Components/ui/button';
import { ConfirmarAcaoDialog } from '../../../_components/ConfirmarAcaoDialog';
import { useSairSemSalvar } from './conferencia';
import type { Erros } from './tipos';

interface Props {
  titulo: string;
  formRef: RefObject<HTMLFormElement | null>;
  erros: Erros;
  rotulos: Record<string, string>;
  sujo: boolean;
  enviando: boolean;
  enviar: { rotulo: string; durante: string; dica: string };
  descarte: { titulo: string; descricao: string; confirmar: string; cancelar: string };
  /** Para onde o Cancelar leva. */
  voltarPara: string;
  onEnviar: () => void;
  children: ReactNode;
}

export default function PaginaDoFormulario({ titulo, formRef, erros, rotulos, sujo, enviando, enviar, descarte, voltarPara, onEnviar, children }: Props) {
  const saida = useSairSemSalvar(sujo && !enviando);

  // Ctrl+Enter (ou ⌘+Enter) envia de qualquer campo. Ouvinte nativo: o que está em gaveta ou diálogo
  // aberto a partir daqui não é filho do <form> no DOM, e o atalho não vale lá.
  const enviarRef = useRef(onEnviar);
  enviarRef.current = onEnviar;
  useEffect(() => {
    const form = formRef.current;
    if (!form) return;
    const aoTeclar = (e: KeyboardEvent) => {
      if (e.key !== 'Enter' || !(e.ctrlKey || e.metaKey)) return;
      e.preventDefault();
      enviarRef.current();
    };
    form.addEventListener('keydown', aoTeclar);
    return () => form.removeEventListener('keydown', aoTeclar);
  }, [formRef]);

  return (
    <Stack gap={0} className="min-h-0 flex-1 bg-background">
      <PageHeader title="Oficina Auto" below={<ModuleTabs modulo="Oficina Auto" />} />
      <Box className="min-h-0 flex-1 overflow-y-auto px-6 pb-7 pt-4 max-md:px-4">
        <form
          ref={formRef}
          noValidate
          aria-labelledby="titulo-do-formulario"
          aria-keyshortcuts="Control+Enter"
          className="mx-auto max-w-[760px] text-[13.5px]"
          onSubmit={(e) => {
            e.preventDefault();
            // O React sobe até aqui o envio da gaveta de item e do cadastro de veículo.
            if (e.target === e.currentTarget) onEnviar();
          }}
        >
          <h2 id="titulo-do-formulario" className="mb-1.5 text-lg font-semibold text-foreground">{titulo}</h2>
          <ResumoDeErros erros={erros} rotulos={rotulos} />
          {children}
          <Inline justify="end" gap={2} className="sticky -bottom-7 z-10 mt-1 bg-background pb-7 pt-3.5">
            <span className="mr-auto text-xs text-muted-foreground max-md:hidden">Ctrl+Enter {enviar.dica}</span>
            <Button type="button" variant="outline" size="sm" className="max-md:flex-1 pointer-coarse:min-h-11" onClick={() => saida.pedirSaida(voltarPara)}>Cancelar</Button>
            <Button type="submit" size="sm" className="max-md:flex-1 pointer-coarse:min-h-11" disabled={enviando}>{enviando ? enviar.durante : enviar.rotulo}</Button>
          </Inline>
        </form>
      </Box>
      <ConfirmarAcaoDialog
        aberto={saida.destino !== null}
        {...descarte}
        destrutivo
        onConfirmar={saida.sair}
        onFechar={saida.ficar}
      />
    </Stack>
  );
}
