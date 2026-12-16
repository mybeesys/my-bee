function resolveLoginUrl() {
    const metaUrl = document.querySelector('meta[name="app-login-url"]')?.content

    if (metaUrl) {
        return metaUrl
    }

    return `${window.location.origin}/login`
}

function redirectToLogin() {
    window.location.replace(resolveLoginUrl())
}

function isLivewireFileUploadRequest(uri) {
    return typeof uri === 'string' && uri.includes('livewire/upload-file')
}

function isLoginLivewireRequest(uri) {
    return typeof uri === 'string' && uri.includes('/livewire/update')
}

document.addEventListener('livewire:init', () => {
    Livewire.hook('request', ({ uri, fail }) => {
        fail(({ status, preventDefault }) => {
            if (status === 419 || status === 401) {
                preventDefault?.()
                redirectToLogin()

                return
            }

            if (typeof FilamentNotification === 'undefined') {
                return
            }

            if (isLivewireFileUploadRequest(uri) && status >= 500) {
                new FilamentNotification()
                    .title('Upload failed')
                    .body('Could not save the file. Check storage permissions on the server.')
                    .danger()
                    .persistent()
                    .send()

                return
            }

            if (isLoginLivewireRequest(uri) && status >= 500) {
                new FilamentNotification()
                    .title('تعذر تسجيل الدخول')
                    .body('تعذر إكمال الطلب. حاول مرة أخرى.')
                    .danger()
                    .send()

                return
            }

            if (status >= 500) {
                new FilamentNotification()
                    .title('حدث خطأ في الخادم')
                    .danger()
                    .persistent()
                    .send()

                return
            }

            new FilamentNotification()
                .title('Something went wrong!')
                .danger()
                .persistent()
                .send()

            preventDefault?.()
        })
    })
})
