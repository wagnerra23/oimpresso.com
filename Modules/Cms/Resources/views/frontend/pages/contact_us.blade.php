@extends('cms::frontend.layouts.app')
@section('site_contact', '1')
@section('title', 'Fale conosco')
@section('meta')
    <meta name="description" content="{{ $page->meta_description ?? 'Agende uma demonstração do oimpresso com a nossa equipe.' }}">
@endsection
@section('css')
    <script>
        try {
            const mode = localStorage.getItem('oi.theme');
            document.documentElement.classList.toggle('dark', mode === 'dark' ||
                (mode !== 'light' && matchMedia('(prefers-color-scheme: dark)').matches));
        } catch {}
    </script>
    @if (is_file(public_path('build-inertia/manifest.json')) || is_file(public_path('hot')))
        @vite('resources/css/inertia.css', 'build-inertia')
    @endif
@endsection
@section('content')
<div class="min-h-screen bg-background text-foreground antialiased">
    <header class="border-b border-border">
        <nav aria-label="Navegação principal" class="mx-auto flex max-w-7xl flex-wrap items-center gap-4 px-4 py-4 sm:gap-7 lg:px-8">
            <a href="/" aria-label="oimpresso — início" class="mr-auto flex items-center gap-2 text-lg font-semibold tracking-tight">
                <span aria-hidden="true" class="inline-flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground">oi</span>oimpresso
            </a>
            <div class="order-last flex w-full justify-between gap-4 text-sm sm:order-none sm:w-auto sm:gap-7">
                <a href="/#recursos">Recursos</a>
                <a href="/pricing">Preços</a>
                <a href="/ajuda">Ajuda</a>
                <a href="/login">Entrar</a>
            </div>
            <a href="#contact_form" class="rounded-lg bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground">Fale conosco</a>
        </nav>
    </header>
    <main class="mx-auto grid max-w-6xl items-start gap-10 px-4 py-12 sm:px-8 lg:grid-cols-2 lg:gap-16 lg:py-24">
      {{-- Envio sem JavaScript: o servidor volta para cá com o resultado, e ele fica no topo, onde a página abre. --}}
      @php $enviou = session('status')['success'] ?? null; @endphp
      @if($errors->any() || $enviou !== null)
        <div role="{{ $enviou ? 'status' : 'alert' }}" id="resultado-envio"
             class="rounded-lg border bg-card p-4 lg:col-span-2 {{ $enviou ? 'border-primary' : 'border-destructive' }}">
          @if($errors->any())
            <p class="font-semibold">A mensagem não foi enviada.</p>
            @foreach($errors->all() as $erro)<p>{{ $erro }}</p>@endforeach
          @elseif($enviou)
            <p>Mensagem enviada. Nossa equipe entrará em contato.</p>
          @else
            <p>Não foi possível enviar. Tente novamente em alguns minutos.</p>
          @endif
        </div>
      @endif
      <section class="min-w-0 break-words">
        <p class="text-sm font-semibold text-primary">Demonstração e atendimento</p>
        @php
            $title = trim($page->title ?? '');
            $intro = trim(strip_tags($page->content ?? ''));
        @endphp
        <h1 class="mt-4 text-balance text-4xl font-semibold tracking-tighter sm:text-6xl">{{ $title && $title !== 'Contact Us' ? $title : 'Fale conosco' }}</h1>
        <div class="mt-6 text-lg text-muted-foreground">{{ $intro && $intro !== 'We are happy to receive your message.' ? $intro : 'Conte o que você vende para marcarmos uma demonstração.' }}</div>
        <p class="mt-6 border-l-2 border-primary pl-4">Para ver um orçamento de lona, traga as medidas, o material e o acabamento. Não precisamos dos dados do seu cliente.</p>
        @php
            $mail_us = (isset($__site_details['mail_us']) && !empty($__site_details['mail_us'])) ? $__site_details['mail_us'] : [];
            $mail_us_collection = collect($mail_us);
            $filtered_mail_us = $mail_us_collection->filter(function ($value, $key) {
                // Placeholder do instalador (*@example.com) nao aparece como contato real.
                return !empty($value['label']) && !empty($value['email'])
                    && ! str_ends_with(strtolower(trim($value['email'])), '@example.com');
            });

            $contact_us = (isset($__site_details['contact_us']) && !empty($__site_details['contact_us'])) ? $__site_details['contact_us'] : [];
            $contact_us_collection = collect($contact_us);
            $filtered_contact_us = $contact_us_collection->filter(function ($value, $key) {
                // Placeholder do instalador (0000000000) nao aparece como telefone real.
                return !empty($value['label']) && !empty($value['num'])
                    && preg_match('/[1-9]/', (string) $value['num']) === 1;
            });
        @endphp
        @if($filtered_contact_us->isNotEmpty())
            <p class="mt-6"><strong>Telefone</strong></p>
            @foreach($filtered_contact_us as $item)
                <a class="block underline" href="tel:{{ $item['num'] }}">{{ $item['label'] }} · {{ $item['num'] }}</a>
            @endforeach
        @endif
        @if($filtered_mail_us->isNotEmpty())
            <p class="mt-6"><strong>E-mail</strong></p>
            @foreach($filtered_mail_us as $item)
                <a class="block underline" href="mailto:{{ $item['email'] }}">{{ $item['label'] }} · {{ $item['email'] }}</a>
            @endforeach
        @endif
      </section>
      <form id="contact_form" method="post" action="{{ route('cms.submit.contact.form') }}"
            class="grid min-w-0 gap-4 rounded-2xl border border-border bg-card p-5 shadow-xl shadow-primary/10 sm:p-8">
        @csrf
        <input type="hidden" name="_gotcha" value="">
        <label>Nome completo
            <input class="mt-1 block w-full rounded-lg border border-input bg-background p-3" name="name" autocomplete="name" maxlength="120" value="{{ old('name') }}" required>
        </label>
        <label>E-mail
            <input class="mt-1 block w-full rounded-lg border border-input bg-background p-3" type="email" name="email" autocomplete="email" maxlength="191" value="{{ old('email') }}" required>
        </label>
        <label>Celular
            <input class="mt-1 block w-full rounded-lg border border-input bg-background p-3" type="tel" name="mobile" autocomplete="tel" maxlength="40" value="{{ old('mobile') }}" required>
        </label>
        <label>Mensagem
            <textarea class="mt-1 block w-full rounded-lg border border-input bg-background p-3" name="message" rows="4" maxlength="5000" required>{{ old('message') }}</textarea>
        </label>
        <button id="submit-btn" class="cursor-pointer rounded-lg bg-primary p-3 font-semibold text-primary-foreground disabled:opacity-60" type="submit">Enviar mensagem</button>
        <p role="status" aria-live="polite" class="empty:hidden"></p>
      </form>
    </main>
    <footer class="border-t border-border py-7 text-center text-sm text-muted-foreground">© {{ date('Y') }} oimpresso. Todos os direitos reservados.</footer>
</div>
@endsection
@section('javascript')
<script>
    document.getElementById('contact_form').addEventListener('submit', async function (event) {
        event.preventDefault();
        const button = this.querySelector('button');
        if (button.disabled) return;
        const status = this.querySelector('[role=status]');
        button.disabled = true;
        status.textContent = 'Enviando…';
        try {
            const response = await fetch(this.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(this),
            });
            const result = await response.json();
            if (response.ok && result.success) {
                this.reset();
                status.textContent = 'Mensagem enviada. Nossa equipe entrará em contato.';
            } else if (response.status === 422 && result.errors) {
                status.textContent = Object.values(result.errors).flat().join(' ');
            } else {
                throw new Error();
            }
        } catch {
            status.textContent = 'Não foi possível enviar. Confira sua conexão e tente novamente.';
        } finally {
            button.disabled = false;
        }
    });
</script>
@endsection
