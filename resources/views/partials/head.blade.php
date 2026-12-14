<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title ? $title.' | ' : '' }}MrHealth</title>
{{-- Runs before first paint so the saved or system theme applies without a flash. --}}
<script>
    (function () {
        try {
            var choice = localStorage.getItem('theme');
            var dark = choice ? choice === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle('dark', dark);
        } catch (e) {}
    })();
</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
@livewireStyles
