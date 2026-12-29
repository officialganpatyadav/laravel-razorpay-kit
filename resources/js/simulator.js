// A stand-in for Razorpay Checkout on your own machine. Never served in production.
window.Razorpay = class {
  constructor(options) {
    this.options = options
    this.failed = () => {}
  }

  on(event, callback) {
    if (event === 'payment.failed') this.failed = callback
  }

  open() {
    const { options } = this
    const dialog = (this.dialog = document.createElement('dialog'))
    dialog.setAttribute('aria-label', 'Payment simulator')
    dialog.style.cssText = 'margin:auto;width:min(360px,calc(100vw - 32px));padding:0;border:0;border-radius:12px;font:15px/1.5 system-ui,sans-serif;color:#111827;background:#fff;box-shadow:0 20px 50px #0005'
    const css = 'display:block;width:100%;margin-top:10px;padding:11px;border-radius:8px;font:inherit;font-weight:600;cursor:pointer;'
    dialog.innerHTML = `
      <div style="padding:16px 20px;background:#fef3c7;color:#78350f;border-radius:12px 12px 0 0"><b>Simulator</b>: nothing is sent to Razorpay.<br><small>To use your keys, set RAZORPAY_SIMULATE=false in .env</small></div>
      <div style="padding:20px">
        <div data-name></div>
        <div data-amount style="font-size:26px;font-weight:700"></div>
        <p data-error role="alert" style="margin:8px 0 0;color:#b91c1c"></p>
        <button data-pay="success" style="${css}border:0;background:#15803d;color:#fff">Payment succeeds</button>
        <button data-pay="failed" style="${css}border:1px solid #b91c1c;background:#fff;color:#b91c1c">Payment fails</button>
        <button data-pay="pending" style="${css}border:1px solid #b45309;background:#fff;color:#92400e">Payment stays pending</button>
        <button data-close style="${css}border:1px solid #d1d5db;background:#fff;color:#374151">Close without paying</button>
      </div>`
    dialog.querySelector('[data-name]').textContent = options.description || options.name
    dialog.querySelector('[data-amount]').textContent = `${options.currency} ${(options.amount / 100).toFixed(2)}`
    dialog.addEventListener('cancel', (event) => {
      event.preventDefault()
      this.dismiss()
    })
    dialog.addEventListener('click', (event) => {
      const button = event.target.closest('button')
      if (button?.hasAttribute('data-close')) this.dismiss()
      else if (button) this.pay(button.dataset.pay)
    })
    document.body.append(dialog)
    dialog.showModal()
  }

  async pay(outcome) {
    const buttons = this.dialog.querySelectorAll('button')
    buttons.forEach((button) => (button.disabled = true))
    const response = await fetch(this.options.simulator, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ order_id: this.options.order_id, result: outcome }),
    })
    const result = await response.json()
    buttons.forEach((button) => (button.disabled = false))
    if (result.razorpay_payment_id) {
      this.close()
      if (this.options.redirect) return this.post(result)
      return this.options.handler(result)
    }
    if (result.pending) return this.dismiss()
    const error = result.error ?? { description: result.message }
    this.dialog.querySelector('[data-error]').textContent = error.description
    this.failed({ error })
  }

  post(fields) {
    const form = document.createElement('form')
    form.method = 'POST'
    form.action = this.options.callback_url
    for (const [name, value] of Object.entries(fields)) form.append(Object.assign(document.createElement('input'), { name, value }))
    document.body.append(form)
    form.submit()
  }

  dismiss() {
    this.close()
    this.options.modal?.ondismiss?.()
  }

  close() {
    this.dialog?.remove()
  }
}
