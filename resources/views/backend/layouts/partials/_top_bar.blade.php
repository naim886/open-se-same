<a class="navbar-brand ps-3 text-start text-lg-center" href="{{route('dashboard.index')}}">
    <img src="{{asset('images/logo-white.png')}}" alt="logo" class="logo">
</a>
<button class="btn btn-link btn-sm order-1 order-lg-0 me-4 me-lg-0" id="sidebarToggle" href="#!"><i class="fas fa-bars"></i></button>

{{-- Utility actions, left-aligned next to the sidebar toggle --}}
<div class="d-flex align-items-center gap-2 me-auto ms-2">
    @if(auth()->user()?->can('settings.update'))
        <form method="POST" action="{{ route('cache.clear') }}" class="m-0" id="cache-clear-form">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-light" title="Clear application cache">
                <i class="fas fa-broom"></i>
                <span class="d-none d-xl-inline ms-1">Clear Cache</span>
            </button>
        </form>
    @endif

    <a href="{{ route('shop.home') }}" target="_blank" rel="noopener"
       class="btn btn-sm btn-outline-light" title="Open the storefront in a new tab">
        <i class="fas fa-external-link-alt"></i>
        <span class="d-none d-xl-inline ms-1">Visit Website</span>
    </a>
</div>

<ul class="navbar-nav ms-auto me-3 me-lg-4 align-items-center">
    <li class="d-none d-lg-block me-2">{{\Illuminate\Support\Facades\Auth::user()?->name}}</li>

    <li class="nav-item dropdown">
        <a class="nav-link dropdown-toggle" id="navbarDropdown" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"><i
                class="fas fa-user fa-fw"></i></a>
        <ul class="dropdown-menu dropdown-menu-end text-center mt-2 shadow-bottom" aria-labelledby="navbarDropdown">
            <li><a class="dropdown-item" href="{{ route('shop.home') }}" target="_blank" rel="noopener">View Store</a></li>
            @if(auth()->user()?->can('settings.view'))
                <li><a class="dropdown-item" href="{{ route('settings.index') }}">Settings</a></li>
            @endif
            <li>
                <hr class="dropdown-divider"/>
            </li>
            <li>
                {{html()->form('POST', route('logout'))->id('logout-form')->open()}}
                {{html()->form()->close()}}
                <button type="button" class="btn mx-auto btn-danger btn-sm" id="logout-button"><i class="fa-solid fa-power-off"></i> Logout
                </button>
            </li>
        </ul>
    </li>
</ul>

{{-- SweetAlert2 injects its own stylesheet after ours, so toasts need !important
     to stay on the dark theme (otherwise white text on a white toast). --}}
<style>
    .swal2-toast.swal2-popup {
        background: var(--bg-surface, #171717) !important;
        color: var(--theme-text-color, #E4F5EC) !important;
        border: 1px solid var(--border-subtle, rgba(255, 255, 255, .10)) !important;
        box-shadow: var(--shadow-md, 0 8px 24px rgba(0, 0, 0, .45)) !important;
    }
    .swal2-toast .swal2-title {
        color: var(--theme-text-color, #E4F5EC) !important;
    }
    .swal2-toast .swal2-html-container {
        color: var(--theme-text-color, #E4F5EC) !important;
    }
    .swal2-popup.swal-admin-popup {
        background: var(--bg-surface, #171717) !important;
        color: var(--theme-text-color, #E4F5EC) !important;
        border: 1px solid var(--border-subtle, rgba(255, 255, 255, .10)) !important;
        border-radius: 14px !important;
        box-shadow: 0 18px 50px rgba(0, 0, 0, .55) !important;
        padding: 26px 24px 22px !important;
    }
    .swal2-popup.swal-admin-popup .swal2-title {
        color: var(--theme-text-color, #E4F5EC) !important;
        font-size: 20px !important;
        font-weight: 700 !important;
    }
    .swal2-popup.swal-admin-popup .swal2-html-container {
        color: rgba(228, 245, 236, .78) !important;
        font-size: 14px !important;
        line-height: 1.65 !important;
        margin-top: 8px !important;
    }
    .swal2-popup.swal-admin-popup .swal2-actions {
        gap: 10px;
        margin-top: 22px !important;
    }
    .swal2-popup.swal-admin-popup .swal2-styled {
        border-radius: 8px !important;
        padding: 9px 20px !important;
        font-size: 13.5px !important;
        font-weight: 600 !important;
        box-shadow: none !important;
    }
    .swal2-popup.swal-admin-popup .swal2-icon {
        margin: 0 auto 14px !important;
    }
    .seo-field-warning {
        display: block;
        margin-top: 3px;
        font-size: 11.5px;
        line-height: 1.4;
        color: var(--theme-text-color, #E4F5EC);
        opacity: .75;
    }
    .seo-field-warning.is-warning {
        color: #ffcf2f;
        opacity: 1;
        font-weight: 600;
    }
    .seo-field-warning.is-ok {
        color: #7ddca8;
        opacity: 1;
    }
</style>
@push('scripts')
    <script>
        // Shared SweetAlert2 helpers for the admin panel.
        window.swalToast = function (message, icon) {
            return Swal.fire({
                toast: true,
                position: 'top-end',
                icon: icon || 'success',
                title: message,
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true
            });
        };

        window.swalNotice = function (title, message, icon) {
            return Swal.fire({
                title: title,
                text: message,
                icon: icon || 'info',
                confirmButtonText: 'OK',
                confirmButtonColor: '#027B50',
                customClass: { popup: 'swal-admin-popup' }
            });
        };

        window.swalConfirmAction = function (options) {
            options = options || {};

            return Swal.fire({
                title: options.title || 'Please confirm',
                text: options.text || '',
                icon: options.icon || 'warning',
                showCancelButton: true,
                confirmButtonText: options.confirmButtonText || 'Yes, continue',
                cancelButtonText: options.cancelButtonText || 'Cancel',
                confirmButtonColor: options.confirmButtonColor || '#027B50',
                cancelButtonColor: '#6c757d',
                reverseButtons: true,
                focusCancel: true,
                customClass: { popup: 'swal-admin-popup' }
            });
        };

        // Upgrade every admin confirmation to a SweetAlert2 dialog:
        // forms with data-confirm="..." or an inline onsubmit="return confirm('...')".
        (function () {
            function extractConfirmMessage(onsubmit) {
                var match = onsubmit.match(/confirm\(\s*(['"])((?:\\[\s\S]|(?!\1)[\s\S])*?)\1\s*\)/);
                if (!match) return null;

                return match[2].replace(/\\(['"\\])/g, '$1');
            }

            document.addEventListener('submit', function (event) {
                var form = event.target;
                if (!form || form.tagName !== 'FORM') return;

                var message = form.getAttribute('data-confirm');

                if (!message) {
                    var onsubmit = form.getAttribute('onsubmit') || '';
                    if (/\bconfirm\s*\(/.test(onsubmit)) {
                        message = extractConfirmMessage(onsubmit);
                    }
                }

                if (!message) return;

                event.preventDefault();
                event.stopPropagation();

                window.swalConfirmAction({
                    title: form.getAttribute('data-confirm-title') || 'Please confirm',
                    text: message,
                    icon: form.getAttribute('data-confirm-icon') || 'warning',
                    confirmButtonText: form.getAttribute('data-confirm-button') || 'Yes, continue',
                    cancelButtonText: form.getAttribute('data-confirm-cancel') || 'Cancel'
                }).then(function (result) {
                    if (!result.isConfirmed) return;
                    HTMLFormElement.prototype.submit.call(form);
                });
            }, true);
        })();
    </script>

    <script>
        // SEO title / meta description counters, warnings and preview for every admin form.
        (function () {
            function warningText(field, kind) {
                var value = field.value.trim();
                var max = kind === 'title' ? 60 : 160;
                var label = kind === 'title' ? 'SEO title' : 'meta description';

                if (value === '') {
                    return {
                        text: 'Missing — the automatic ' + label + ' fallback will be used.',
                        state: 'warning'
                    };
                }

                if (value.length > max) {
                    return {
                        text: 'Over the recommended ' + max + ' characters — search engines may truncate it.',
                        state: 'warning'
                    };
                }

                return {
                    text: 'Looks good (' + value.length + '/' + max + ' characters).',
                    state: 'ok'
                };
            }

            function syncField(form, field, kind) {
                if (!field) return;

                var value = field.value.trim();
                var max = kind === 'title' ? 60 : 160;
                var counter = form.querySelector('[data-seo-counter-for="' + field.id + '"]');

                if (counter) {
                    counter.textContent = value.length;
                    counter.classList.toggle('seo-counter-over', value.length > max);
                }

                var warning = form.querySelector('[data-seo-warning-for="' + field.id + '"]');
                if (warning) {
                    var info = warningText(field, kind);
                    warning.textContent = info.text;
                    warning.classList.toggle('is-warning', info.state === 'warning');
                    warning.classList.toggle('is-ok', info.state === 'ok');
                }

                if (kind === 'title') {
                    var previewTitle = form.querySelector('[data-seo-preview-title]');
                    if (previewTitle) {
                        previewTitle.textContent = value || previewTitle.getAttribute('data-seo-fallback') || 'Page title preview';
                    }
                } else {
                    var previewDesc = form.querySelector('[data-seo-preview-desc]');
                    if (previewDesc) {
                        previewDesc.textContent = value || previewDesc.getAttribute('data-seo-fallback') || 'Meta description preview — start typing above to see how the result will look.';
                    }
                }
            }

            function initSeoForm(form) {
                var title = form.querySelector('[data-seo-title]');
                var desc = form.querySelector('[data-seo-description]');

                if (!title && !desc) return;

                if (title) {
                    title.setAttribute('data-seo-bound', '1');
                    title.addEventListener('input', function () { syncField(form, title, 'title'); });
                }

                if (desc) {
                    desc.setAttribute('data-seo-bound', '1');
                    desc.addEventListener('input', function () { syncField(form, desc, 'description'); });
                }

                if (title) syncField(form, title, 'title');
                if (desc) syncField(form, desc, 'description');
            }

            window.seoInitForms = function (root) {
                (root || document).querySelectorAll('form').forEach(function (form) {
                    if (form.querySelector('[data-seo-title]:not([data-seo-bound]), [data-seo-description]:not([data-seo-bound])')) {
                        initSeoForm(form);
                    }
                });
            };

            window.seoInitForms(document);
        })();
    </script>

    <script>
        $('#logout-button').on('click', function (e) {
            e.preventDefault();
            Swal.fire({
                title: "Are you sure?",
                text: "You will be logged out form system!",
                icon: "warning",
                showCancelButton: true,
                confirmButtonColor: "#3085d6",
                cancelButtonColor: "#d33",
                confirmButtonText: "Yes, logout!"
            }).then((result) => {
                if (result.isConfirmed) {
                    $('#logout-form').submit();
                }
            });
        })
    </script>

    <script>
        // Clear-cache button: confirm, POST without a page reload, toast the result.
        (function () {
            var form = document.getElementById('cache-clear-form');
            if (!form) return;

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                var button = form.querySelector('button');
                var idleHtml = button.innerHTML;

                Swal.fire({
                    title: 'Clear all caches?',
                    text: 'Config, routes, views, events, data and the permission map will be rebuilt.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, clear it',
                    confirmButtonColor: '#027B50',
                    cancelButtonColor: '#6c757d'
                }).then(function (result) {
                    if (!result.isConfirmed) return;

                    button.disabled = true;
                    button.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

                    fetch(form.action, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: new FormData(form)
                    })
                    .then(function (response) { return response.json(); })
                    .then(function (data) {
                        Swal.fire({
                            toast: true,
                            position: 'top-end',
                            icon: data.ok ? 'success' : 'error',
                            title: data.message,
                            showConfirmButton: false,
                            timer: 3000,
                            timerProgressBar: true
                        });
                    })
                    .catch(function () {
                        // Network/JSON failure: fall back to a normal submit.
                        form.submit();
                    })
                    .finally(function () {
                        button.disabled = false;
                        button.innerHTML = idleHtml;
                    });
                });
            });
        })();
    </script>
@endpush
