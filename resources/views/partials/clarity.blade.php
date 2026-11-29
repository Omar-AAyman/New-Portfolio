{{-- Microsoft Clarity. Omitted unless CLARITY_PROJECT_ID is set, and never on admin or dashboard routes. --}}
@php($clarityId = config('services.clarity.project_id'))
@if (filled($clarityId) && ! request()->is('admin', 'admin/*', 'dashboard', 'dashboard/*'))
    <script type="text/javascript">
        (function(c,l,a,r,i,t,y){
            c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
            t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
            y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
        })(window, document, "clarity", "script", @json($clarityId));
    </script>
@endif
