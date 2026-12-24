"""Texto vindo do Firebird em WIN1252 (sem depender do driver, para dar para testar)."""


def win1252_aceita_os_5_bytes_sem_caractere() -> None:
    """O WIN1252 não define 0x81, 0x8D, 0x8F, 0x90 e 0x9D, e o cp1252 do Python recusa esses
    bytes: a leitura da linha inteira para com UnicodeDecodeError. O Delphi grava e lê esses
    bytes (o Windows os converte para os controles U+0081, U+008D...), e na cópia da Extreme de
    11/12/2026 dois PRODUTO.DESCRICAO têm um 0x81 solto. Aqui eles passam a ser lidos como esses
    mesmos controles; quem grava texto tira os controles com `sem_controles()`.
    Vale para o processo inteiro, e só muda o resultado desses 5 bytes."""
    import encodings.cp1252 as _cp
    tabela = list(_cp.decoding_table)
    for b in (0x81, 0x8D, 0x8F, 0x90, 0x9D):
        if tabela[b] == "\ufffe":
            tabela[b] = chr(b)
    _cp.decoding_table = "".join(tabela)


def sem_controles(texto):
    """Tira os controles C1 (U+0080 a U+009F), que no WIN1252 só aparecem como lixo."""
    if not isinstance(texto, str):
        return texto
    return "".join(c for c in texto if not 0x80 <= ord(c) <= 0x9F)
