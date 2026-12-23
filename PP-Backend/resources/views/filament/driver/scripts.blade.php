<script>
    // The Back button brings a page back as it was, with a customer the driver may have finished with.
    addEventListener('pageshow', (event) => event.persisted && location.reload())

    // Shrinks a photo as soon as it's taken. Filament can do it too, but takes several seconds
    // on a phone, and some phones run out of memory. A redrawn photo also has no location in it.
    document.addEventListener('change', async (event) => {
        const input = event.target

        if (! input.matches('.filepond--browser') || ! input.files.length || input.shrunk) {
            input.shrunk = false
            return
        }

        event.stopImmediatePropagation()

        try {
            const photo = new Image()
            photo.src = URL.createObjectURL(input.files[0])
            await photo.decode()

            const scale = Math.min(1, 1600 / Math.max(photo.naturalWidth, photo.naturalHeight))
            const canvas = document.createElement('canvas')
            canvas.width = Math.round(photo.naturalWidth * scale)
            canvas.height = Math.round(photo.naturalHeight * scale)
            canvas.getContext('2d').drawImage(photo, 0, 0, canvas.width, canvas.height)
            URL.revokeObjectURL(photo.src)

            const small = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.8))
            const files = new DataTransfer()
            files.items.add(new File([small], 'photo.jpg', { type: 'image/jpeg' }))
            input.files = files.files
        } catch {
            // not a picture this browser can read, so the form decides what to do with it
        }

        input.shrunk = true
        input.dispatchEvent(new Event('change', { bubbles: true }))
    }, true)
</script>
