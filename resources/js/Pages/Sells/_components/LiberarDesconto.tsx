// A gerente libera, no próprio aviso, a venda recusada pelo limite de desconto (UC-VLOJ-235 e 236).
// O servidor manda `precisa_da_gerente` só quando a recusa é essa e a chave está ligada. A senha vive só neste campo:
// some ao enviar e ao fechar, não entra no rascunho da venda.
import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';

interface Props { pedido?: string; motivo?: string; salvarDeNovo: () => void }

export default function LiberarDesconto({ pedido, motivo, salvarDeNovo }: Props) {
  const [aberto, setAberto] = useState(false);
  const [usuario, setUsuario] = useState('');
  const [senha, setSenha] = useState('');
  const [erro, setErro] = useState('');
  const [enviando, setEnviando] = useState(false);
  // Cada recusa traz um pedido novo: abre de novo mesmo depois de fechado.
  useEffect(() => { setAberto(!!pedido); setSenha(''); setErro(''); }, [pedido]);

  function fechar() { setAberto(false); setSenha(''); setUsuario(''); setErro(''); }

  async function liberar() {
    if (!pedido || !usuario.trim() || !senha || enviando) return;
    setEnviando(true);
    const r = await enviarJson('/sells/liberar-desconto', { pedido, username: usuario.trim(), password: senha });
    setEnviando(false);
    setSenha('');
    if (!r.ok) { setErro(Object.values(r.erros)[0] ?? ''); return; }
    fechar();
    salvarDeNovo();
  }

  return (
    <Dialog open={aberto} onOpenChange={(a) => { if (!a) fechar(); }}>
      <DialogContent className="sm:max-w-sm">
        <form autoComplete="off" onSubmit={(e) => { e.preventDefault(); e.stopPropagation(); void liberar(); }}>
          <DialogHeader>
            <DialogTitle>Precisa da gerente</DialogTitle>
            <DialogDescription>{motivo} A gerente pode liberar só esta venda, com o usuário e a senha dela.</DialogDescription>
          </DialogHeader>
          <Stack gap={3} align="stretch" className="py-4">
            <Stack gap={1} align="stretch">
              <Label htmlFor="liberar-usuario">Usuário da gerente</Label>
              <Input id="liberar-usuario" autoComplete="off" autoCapitalize="none" spellCheck={false} value={usuario} onChange={(e) => setUsuario(e.target.value)} />
            </Stack>
            <Stack gap={1} align="stretch">
              <Label htmlFor="liberar-senha">Senha da gerente</Label>
              {/* new-password: o navegador da vendedora não oferece guardar a senha da gerente. */}
              <Input id="liberar-senha" type="password" autoComplete="new-password" value={senha} onChange={(e) => setSenha(e.target.value)} />
            </Stack>
            {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          </Stack>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={fechar}>Voltar e ajustar</Button>
            <Button type="submit" disabled={!usuario.trim() || !senha || enviando}>Liberar e salvar</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
