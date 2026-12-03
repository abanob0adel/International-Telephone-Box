/**
 * Phone verification by one-time code (OTP).
 *
 * Adds a "Send code" button to enabled phone fields. The code input takes the
 * field's place until the number is verified; until then the form can't be
 * sent. The server checks WooCommerce and Contact Form 7 again on submit, so
 * this script is the visitor's side only. Loaded only while OTP is active.
 */
(function () {
  "use strict";

  const config = window.inteleboxConfig && window.inteleboxConfig.otp;
  if (!config || !config.restUrl) return;

  const S = config.strings || {};
  const LOCATIONS = config.locations || {};
  // Numbers this logged-in user already verified (empty for guests).
  const KNOWN = Array.isArray(config.verified) ? config.verified : [];

  // WooCommerce phone fields: classic ids use "_", the Checkout block "-".
  const WC_BILLING = ["billing_phone", "billing-phone"];
  const WC_OTHER = /^(shipping[_-]phone)$/;

  const controllers = new WeakMap();
  let uid = 0;

  function format(text, values) {
    let i = 0;
    return String(text).replace(/%(\d+\$)?[sd]/g, function (match, position) {
      const index = position ? parseInt(position, 10) - 1 : i++;
      return values[index] !== undefined ? values[index] : match;
    });
  }

  /** Which setting covers this field, or null when no code is asked. */
  function locationOf(input) {
    if (WC_BILLING.indexOf(input.id) !== -1) {
      return config.isCheckout ? "woocommerce" : null;
    }
    if (WC_OTHER.test(input.id)) return null;
    if (input.closest(".wpcf7")) return "cf7";
    return "other";
  }

  function post(path, body) {
    const headers = { "Content-Type": "application/json" };
    if (config.nonce) headers["X-WP-Nonce"] = config.nonce;
    return fetch(config.restUrl + path, {
      method: "POST",
      credentials: "same-origin",
      headers: headers,
      body: JSON.stringify(body),
    }).then(function (res) {
      return res
        .json()
        .catch(function () {
          return {};
        })
        .then(function (data) {
          if (res.ok) return data;
          const error = new Error((data && data.message) || S.network);
          error.code = (data && data.code) || "unavailable";
          error.status = res.status;
          error.data = (data && data.data) || {};
          throw error;
        });
    });
  }

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  }

  function button(className, text) {
    const b = el("button", "intelebox-otp__button " + className, text);
    b.type = "button";
    return b;
  }

  /**
   * One verification panel per phone field.
   */
  function Controller(input, iti) {
    this.input = input;
    this.iti = iti;
    this.request = "";
    this.verified = "";
    this.bypass = false;
    this.timer = null;
    // The Checkout block wraps the input in its own floating-label box.
    this.fieldBox =
      input.closest(".wc-block-components-text-input") || input.closest(".iti") || input;
    this.build();
    this.bind();

    const number = this.number();
    if (number && KNOWN.indexOf(number) !== -1) this.setVerified(number);
    else this.setState("number");
  }

  Controller.prototype.number = function () {
    try {
      return this.iti.isValidNumberPrecise() ? this.iti.getNumber() : "";
    } catch (e) {
      return "";
    }
  };

  Controller.prototype.build = function () {
    const id = "intelebox-otp-" + ++uid;

    // A re-rendered field (Checkout block) may leave the old panel behind.
    const old = this.fieldBox.nextElementSibling;
    if (old && old.classList.contains("intelebox-otp")) old.remove();

    const panel = el("div", "intelebox-otp");
    this.panel = panel;

    this.sendButton = button("intelebox-otp__send", S.send);

    this.codeBox = el("div", "intelebox-otp__code");
    this.codeLabel = el("label", "intelebox-otp__label");
    this.codeLabel.htmlFor = id;
    const row = el("div", "intelebox-otp__row");
    this.codeInput = el("input", "intelebox-otp__input");
    this.codeInput.id = id;
    this.codeInput.type = "text";
    this.codeInput.inputMode = "numeric";
    this.codeInput.autocomplete = "one-time-code";
    this.codeInput.maxLength = 8;
    this.codeInput.dir = "ltr";
    // Never submitted with the form.
    this.codeInput.removeAttribute("name");
    this.verifyButton = button("intelebox-otp__verify", S.verify);
    row.append(this.codeInput, this.verifyButton);

    const links = el("p", "intelebox-otp__links");
    this.changeButton = button("intelebox-otp__link", S.change);
    this.resendButton = button("intelebox-otp__link", S.resend);
    links.append(this.changeButton, this.resendButton);

    this.codeBox.append(this.codeLabel, row);
    if (config.sandbox) this.codeBox.append(el("p", "intelebox-otp__hint", S.sandbox));
    this.codeBox.append(links);

    this.doneBox = el("p", "intelebox-otp__done");
    const mark = el("span", "intelebox-otp__mark", "✓ " + S.verified);
    this.doneChange = button("intelebox-otp__link", S.change);
    this.doneBox.append(mark, this.doneChange);

    this.message = el("p", "intelebox-otp__message");
    this.message.setAttribute("role", "alert");

    panel.append(this.sendButton, this.codeBox, this.doneBox, this.message);
    this.fieldBox.insertAdjacentElement("afterend", panel);
  };

  Controller.prototype.bind = function () {
    const self = this;

    this.sendButton.addEventListener("click", function () {
      self.send();
    });
    this.verifyButton.addEventListener("click", function () {
      self.verify();
    });
    this.resendButton.addEventListener("click", function () {
      self.resend();
    });
    this.changeButton.addEventListener("click", function () {
      self.reset(true);
    });
    this.doneChange.addEventListener("click", function () {
      self.reset(true);
    });
    // Enter verifies the code; it must not submit the form.
    this.codeInput.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        e.preventDefault();
        self.verify();
      }
    });

    const onEdit = function () {
      if (self.state === "verified" && self.number() !== self.verified) self.reset(false);
      self.refreshSend();
    };
    ["input", "countrychange", "keyup", "change"].forEach(function (type) {
      self.input.addEventListener(type, onEdit);
    });

    const form = this.input.closest("form");
    if (form) {
      // Capture phase, so the check runs before the form plugin's own handler.
      form.addEventListener(
        "submit",
        function (e) {
          if (self.blocksSubmit()) {
            e.preventDefault();
            e.stopImmediatePropagation();
            self.show(S.required);
            if (self.state === "number") self.sendButton.focus();
            else self.codeInput.focus();
          }
        },
        true
      );
    }
  };

  Controller.prototype.blocksSubmit = function () {
    if (!this.panel.isConnected || this.bypass) return false;
    if (this.input.value.trim() === "") return false;
    return this.state !== "verified";
  };

  Controller.prototype.setState = function (state) {
    this.state = state;
    this.panel.dataset.state = state;
    const coding = state === "code";
    this.sendButton.hidden = state !== "number" && state !== "sending";
    this.codeBox.hidden = !coding;
    this.doneBox.hidden = state !== "verified";
    // A class, not `hidden`: theme and library CSS set display on these boxes.
    this.fieldBox.classList.toggle("intelebox-otp-hidden", coding);
    this.input.readOnly = state === "sending" || state === "verified";
    this.refreshSend();
    this.syncBlocks();
  };

  Controller.prototype.refreshSend = function () {
    const busy = this.state === "sending";
    this.sendButton.textContent = busy ? S.sending : S.send;
    this.sendButton.disabled = busy || !this.number();
  };

  Controller.prototype.show = function (text) {
    this.message.textContent = text || "";
  };

  Controller.prototype.fail = function (error) {
    if (error.code === "unavailable" && config.failOpen) {
      // The server lets the form through too while the service is down.
      this.bypass = true;
      this.syncBlocks();
      this.show(S.unavailable);
      return;
    }
    this.show(error.message || S.network);
    if (error.data && error.data.retry_after) this.countdown(error.data.retry_after);
  };

  Controller.prototype.send = function () {
    const number = this.number();
    if (!number) return;
    const self = this;
    this.show("");
    this.setState("sending");
    post("otp/send", { phone: number })
      .then(function (data) {
        self.request = data.request;
        self.phone = number;
        const channel = (S.channels && S.channels[data.channel]) || data.channel;
        self.codeLabel.textContent = format(S.codeLabel, [data.masked || number, channel]);
        self.codeInput.value = "";
        self.setState("code");
        self.countdown(data.resend_in || 30);
        self.codeInput.focus();
      })
      .catch(function (error) {
        self.setState("number");
        self.fail(error);
      });
  };

  Controller.prototype.verify = function () {
    const code = this.codeInput.value.replace(/\D/g, "");
    if (!code || this.verifyButton.disabled) return;
    const self = this;
    this.show("");
    this.verifyButton.disabled = true;
    this.verifyButton.textContent = S.verifying;
    post("otp/verify", { request: this.request, code: code })
      .then(function () {
        self.setVerified(self.phone);
      })
      .catch(function (error) {
        self.fail(error);
        // A used-up request needs a new code: back to the number.
        if (error.code === "expired" || error.code === "too_many_attempts") self.reset(false, true);
        else self.codeInput.select();
      })
      .then(function () {
        self.verifyButton.disabled = false;
        self.verifyButton.textContent = S.verify;
      });
  };

  Controller.prototype.resend = function () {
    if (this.resendButton.disabled) return;
    const self = this;
    this.show("");
    this.resendButton.disabled = true;
    post("otp/resend", { request: this.request })
      .then(function (data) {
        self.countdown(data.resend_in || 30);
        self.codeInput.focus();
      })
      .catch(function (error) {
        self.fail(error);
        if (error.code === "expired") self.reset(false, true);
        else self.resendButton.disabled = false;
      });
  };

  Controller.prototype.countdown = function (seconds) {
    const self = this;
    clearInterval(this.timer);
    let left = Math.max(1, Math.round(seconds));
    const tick = function () {
      if (left <= 0) {
        clearInterval(self.timer);
        self.resendButton.disabled = false;
        self.resendButton.textContent = S.resend;
        self.refreshSend();
        return;
      }
      self.resendButton.disabled = true;
      self.resendButton.textContent = format(S.resendIn, [left]);
      left--;
    };
    tick();
    this.timer = setInterval(tick, 1000);
  };

  Controller.prototype.setVerified = function (number) {
    clearInterval(this.timer);
    this.verified = number;
    this.request = "";
    this.show("");
    this.setState("verified");
  };

  /**
   * Back to the number. `focus` moves focus to the phone field; `keepMessage`
   * keeps the error that caused the reset.
   */
  Controller.prototype.reset = function (focus, keepMessage) {
    clearInterval(this.timer);
    this.verified = "";
    this.request = "";
    if (!keepMessage) this.show("");
    this.setState("number");
    if (focus) this.input.focus();
  };

  /** The Checkout block blocks the order through its validation store. */
  Controller.prototype.syncBlocks = function () {
    if (this.input.id !== "billing-phone") return;
    const data = window.wp && window.wp.data;
    if (!data) return;
    const validation = data.dispatch("wc/store/validation");
    if (!validation) return;
    if (this.blocksSubmit()) {
      validation.setValidationErrors({
        billing_phone: { message: S.required, hidden: this.state === "number" },
      });
    } else {
      validation.clearValidationError("billing_phone");
    }
  };

  function attach(input, iti) {
    if (!input || !iti || controllers.has(input)) return;
    const location = locationOf(input);
    if (!location || !LOCATIONS[location]) return;
    const controller = new Controller(input, iti);
    controllers.set(input, controller);

    // woocommerce-blocks.js clears the field's error after a valid blur;
    // put ours back afterwards while the number isn't verified.
    input.addEventListener("intelebox:validated", function () {
      setTimeout(function () {
        controller.refreshSend();
        controller.syncBlocks();
      }, 10);
    });
  }

  document.addEventListener("intelebox:init", function (e) {
    attach(e.detail.input, e.detail.iti);
  });

  // Fields enhanced before this script ran (e.g. delayed script loading).
  function attachExisting() {
    if (!window.intlTelInput || !window.intlTelInput.getInstance) return;
    document.querySelectorAll("input.iti__tel-input").forEach(function (input) {
      attach(input, window.intlTelInput.getInstance(input));
    });
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", attachExisting);
  } else {
    attachExisting();
  }
})();
