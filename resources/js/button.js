// Runs every <x-razorpay-button>. One listener on the document, so buttons added
// later by Livewire, Turbo, Alpine or AJAX work too.
(() => {
  if (window.__razorpayKit) return
  window.__razorpayKit = true

  let scriptLoading = null
  let active = null

  function loadCheckout(src) {
    if (window.Razorpay) return Promise.resolve()
    scriptLoading ??= new Promise((resolve, reject) => {
      const script = document.createElement('script')
      script.src = src
      script.onload = resolve
      script.onerror = () => {
        script.remove()
        scriptLoading = null
        reject(new Error('Could not load Razorpay. Check your connection or ad blocker and try again.'))
      }
      document.head.append(script)
    })
    return scriptLoading
  }

  // Fires on the button and bubbles: razorpay:open, success, failed, dismissed, error.
  // preventDefault() on success, failed or dismissed stops the redirect.
  function emit(button, name, detail) {
    const target = button.isConnected ? button : document
    return target.dispatchEvent(new CustomEvent(`razorpay:${name}`, { bubbles: true, cancelable: true, detail }))
  }

  // The same field names Razorpay itself posts in redirect mode.
  function errorFields(error) {
    return { 'error[code]': error?.code, 'error[description]': error?.description }
  }

  function submit(url, fields) {
    const form = document.createElement('form')
    form.method = 'POST'
    form.action = url
    form.hidden = true
    for (const [name, value] of Object.entries(fields)) {
      const input = document.createElement('input')
      input.name = name
      input.value = value ?? ''
      form.append(input)
    }
    document.body.append(form)
    form.submit()
  }

  // Checkout's own close() leaves it on screen, so it is hidden here too. Hidden, not
  // removed: Checkout uses the same element for the next payment.
  function hideCheckout(checkout, overflow) {
    checkout.close?.()
    document.querySelectorAll('.razorpay-container').forEach((modal) => (modal.style.display = 'none'))
    document.body.style.overflow = overflow // Checkout locks scrolling while it is open.
  }

  async function start(button) {
    if (active) return
    active = button
    button.disabled = true
    button.setAttribute('aria-busy', 'true')

    const settings = JSON.parse(button.dataset.razorpay)
    let finished = false
    const { overflow } = document.body.style
    const release = () => {
      active = null
      button.disabled = false
      button.removeAttribute('aria-busy')
    }
    const finish = (name, detail, fields) => {
      if (finished) return
      finished = true
      if (!emit(button, name, detail) || !fields) return release()
      submit(settings.callback, fields) // Stays disabled: the page is leaving.
    }

    // Closed without a result: the customer may have paid in their bank or UPI app.
    const dismissed = async () => {
      if (finished) return
      finished = true
      if (!emit(button, 'dismissed') || !settings.status) return release()
      try {
        const response = await fetch(settings.status, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(10000) })
        const { url } = await response.json()
        if (url) return location.assign(url) // Stays disabled: the page is leaving.
      } catch {
        // The webhook or razorpay:reconcile still catches it.
      }
      release()
    }

    try {
      await loadCheckout(settings.src)
      let failure = null
      const options = {
        ...settings.options,
        modal: {
          ...settings.options.modal,
          // After a failed attempt the server is told why. A plain close changes nothing.
          ondismiss: () => (failure ? finish('failed', failure, errorFields(failure)) : dismissed()),
        },
      }
      if (!options.redirect) options.handler = (response) => finish('success', response, response)
      if (settings.simulator) options.simulator = settings.simulator

      const checkout = new window.Razorpay(options)
      checkout.on('payment.failed', ({ error }) => {
        // Checkout can report the previous order's failure once more.
        const failedOrder = error?.metadata?.order_id
        if (failedOrder && failedOrder !== settings.options.order_id) return
        failure = error
        if (settings.closeOnFailure) {
          hideCheckout(checkout, overflow)
          finish('failed', error, errorFields(error))
        }
      })
      checkout.open()
      emit(button, 'open')
    } catch (error) {
      release()
      if (emit(button, 'error', error)) alert(error.message)
    }
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest?.('button[data-razorpay]')
    if (button) start(button)
  })

  // Back button: browsers may restore the page with the button still disabled.
  window.addEventListener('pageshow', (event) => {
    if (!event.persisted || !active) return
    active.disabled = false
    active.removeAttribute('aria-busy')
    active = null
  })
})()
