"use strict";

const themeToggleButtons = document.querySelectorAll("[data-theme-toggle]");
let savedTheme = "light";
try {
  savedTheme = localStorage.getItem("dar-rms-theme") || "light";
} catch {
  savedTheme = "light";
}
if (savedTheme === "dark") document.documentElement.dataset.theme = "dark";

const updateThemeToggleState = () => {
  const isDark = document.documentElement.dataset.theme === "dark";
  themeToggleButtons.forEach((button) => button.setAttribute("aria-pressed", String(isDark)));
};
updateThemeToggleState();
themeToggleButtons.forEach((button) => {
  button.addEventListener("click", () => {
    const isDark = document.documentElement.dataset.theme !== "dark";
    if (isDark) {
      document.documentElement.dataset.theme = "dark";
    } else {
      delete document.documentElement.dataset.theme;
    }
    try {
      localStorage.setItem("dar-rms-theme", isDark ? "dark" : "light");
    } catch {
      // Keep the in-page theme toggle working if storage is unavailable.
    }
    updateThemeToggleState();
  });
});

document.querySelectorAll("[data-logbook-filters]").forEach((form) => {
  const searchInput = form.querySelector('input[type="search"]');
  let searchTimer;

  form.querySelectorAll('select, input[type="date"]').forEach((filter) => {
    filter.addEventListener("change", () => {
      window.clearTimeout(searchTimer);
      form.requestSubmit();
    });
  });

  searchInput?.addEventListener("input", () => {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => form.requestSubmit(), 350);
  });
});

document.querySelectorAll("[data-reset-dialog]").forEach((button) => {
  button.addEventListener("click", () => {
    const dialog = document.getElementById(button.dataset.resetDialog);
    if (!(dialog instanceof HTMLDialogElement)) return;
    dialog.showModal();
    dialog.querySelector('input[name="new_password"]')?.focus();
  });
});

document.querySelectorAll("[data-close-dialog]").forEach((button) => {
  button.addEventListener("click", () => {
    const dialog = button.closest("dialog");
    if (dialog instanceof HTMLDialogElement) dialog.close();
  });
});

document.querySelectorAll("[data-password-toggle]").forEach((toggle) => {
  toggle.addEventListener("click", () => {
    const input = document.getElementById(toggle.dataset.passwordToggle);
    if (!(input instanceof HTMLInputElement)) return;

    const showPassword = input.type === "password";
    input.type = showPassword ? "text" : "password";
    toggle.setAttribute("aria-pressed", String(showPassword));
    toggle.setAttribute(
      "aria-label",
      showPassword ? "Hide password" : "Show password",
    );
  });
});

const deliveryLabels = {
  handcarry: "Handcarry",
  email: "Email",
  jrs: "JRS",
  philpost: "PhilPost",
  odts: "ODTS",
};

document.querySelectorAll("[data-service-picker]").forEach((picker) => {
  let initialMethods = [];
  let initialDetails = {};
  try {
    initialMethods = JSON.parse(picker.dataset.initialMethods || "[]");
    initialDetails = JSON.parse(picker.dataset.initialDetails || "{}");
  } catch {
    initialMethods = [];
    initialDetails = {};
  }

  const syncRows = () => {
    const rows = Array.from(picker.querySelectorAll(".service-picker-row"));
    const selectedMethods = rows.map((row) => row.querySelector("select")?.value).filter(Boolean);
    rows.forEach((row) => {
      const select = row.querySelector("select");
      const selected = select.value;
      const removeButton = row.querySelector(".remove-service-button");
      if (removeButton) removeButton.hidden = rows.length < 2;
      select.querySelectorAll("option").forEach((option) => {
        option.disabled = option.value !== "" && selectedMethods.includes(option.value) && option.value !== selected;
      });
    });
    const addButton = document.querySelector(`[data-add-service="${picker.id}"]`);
    if (addButton) addButton.hidden = selectedMethods.length === 0;
  };

  const addRow = (selectedMethod = "") => {
    const row = document.createElement("div");
    row.className = "service-picker-row";
    const serviceSelect = document.createElement("select");
    serviceSelect.name = "delivery_methods[]";
    serviceSelect.required = true;
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = "Choose a messengerial service";
    placeholder.disabled = true;
    placeholder.selected = selectedMethod === "";
    serviceSelect.append(placeholder);
    const detailFields = [];
    Object.entries(deliveryLabels).forEach(([method, labelText]) => {
      const option = document.createElement("option");
      option.value = method;
      option.textContent = labelText;
      option.selected = method === selectedMethod;
      serviceSelect.append(option);

      const details = document.createElement("div");
      details.className = "service-detail-field";
      details.dataset.method = method;
      details.hidden = method !== selectedMethod;
      const detailInputs = method === "handcarry"
        ? [
            ["handcarry_name", "Handcarry name"],
            ["receiver_name", "Name of receiver"],
          ]
        : method === "jrs"
          ? [["reference", "JRS reference"], ["receiver_name", "Name of receiver"]]
          : method === "philpost"
            ? [["reference", "PhilPost reference"], ["receiver_name", "Name of receiver"]]
            : [["", `${labelText} details`]];
      detailInputs.forEach(([fieldName, fieldLabel]) => {
        const detailsLabel = document.createElement("label");
        const input = document.createElement("input");
        input.type = "text";
        input.name = fieldName
          ? `delivery_details[${method}][${fieldName}]`
          : `delivery_details[${method}]`;
        input.maxLength = 200;
        input.required = method === selectedMethod;
        input.disabled = method !== selectedMethod;
        const storedDetail = initialDetails[method];
        input.value = fieldName
          ? (typeof storedDetail === "object" && storedDetail !== null ? storedDetail[fieldName] || "" : ((fieldName === "handcarry_name" || fieldName === "reference") && typeof storedDetail === "string" ? storedDetail : ""))
          : (typeof storedDetail === "string" ? storedDetail : "");
        input.placeholder = fieldLabel;
        input.id = `${picker.id}-${rowsafe(method)}-${fieldName || "details"}-${Math.random().toString(36).slice(2, 7)}`;
        detailsLabel.htmlFor = input.id;
        detailsLabel.textContent = fieldLabel;
        details.append(detailsLabel, input);
      });
      detailFields.push(details);
    });
    serviceSelect.addEventListener("change", () => {
      row.querySelectorAll(".service-detail-field").forEach((field) => {
        const active = field.dataset.method === serviceSelect.value;
        field.hidden = !active;
        field.querySelectorAll("input").forEach((detailInput) => {
          detailInput.disabled = !active;
          detailInput.required = active;
        });
      });
      syncRows();
    });
    row.append(serviceSelect, ...detailFields);

    const remove = document.createElement("button");
    remove.type = "button";
    remove.className = "remove-service-button";
    remove.textContent = "Remove service";
    remove.addEventListener("click", () => {
      row.remove();
      syncRows();
    });
    row.append(remove);
    picker.append(row);
    picker.querySelector(".service-picker-fallback")?.remove();
    syncRows();
  };

  const rowsafe = (value) => value.replace(/[^a-z0-9_-]/gi, "-");
  if (Array.isArray(initialMethods) && initialMethods.length) {
    initialMethods.forEach((method) => addRow(method));
  } else {
    addRow();
  }
  document.querySelector(`[data-add-service="${picker.id}"]`)?.addEventListener("click", () => addRow());
});

document.addEventListener("click", (event) => {
  if (!(event.target instanceof Element)) return;

  const routingSlipButton = event.target.closest("[data-print-routing-slip]");
  if (routingSlipButton instanceof HTMLButtonElement) {
    const routingSlip = document.getElementById(
      `incoming-routing-slip-${routingSlipButton.dataset.printRoutingSlip}`,
    );
    if (!(routingSlip instanceof HTMLElement)) return;

    const finishPrinting = () => {
      document.body.classList.remove("print-routing-slip-mode");
      routingSlip.classList.remove("print-target");
    };
    document.body.classList.add("print-routing-slip-mode");
    routingSlip.classList.add("print-target");
    window.addEventListener("afterprint", finishPrinting, { once: true });
    window.print();
    return;
  }

  if (event.target.closest("[data-print-logbook]")) {
    window.print();
    return;
  }

  const button = event.target.closest("[data-print-record]");
  if (!(button instanceof HTMLButtonElement)) return;

  const record = button.closest(".outgoing-record");
  if (!(record instanceof HTMLElement)) return;

  const finishPrinting = () => {
    document.body.classList.remove("print-record-mode");
    record.classList.remove("print-target");
  };
  document.body.classList.add("print-record-mode");
  record.classList.add("print-target");
  window.addEventListener("afterprint", finishPrinting, { once: true });
  window.print();
});

document.querySelectorAll("form").forEach((form) => {
  form.addEventListener("submit", (event) => {
    if (!form.checkValidity()) return;

    const confirmation = form.dataset.confirm;
    if (confirmation && !window.confirm(confirmation)) {
      event.preventDefault();
      return;
    }

    const submitButton = form.querySelector('button[type="submit"]');
    if (!(submitButton instanceof HTMLButtonElement)) return;

    submitButton.disabled = true;
    submitButton.setAttribute("aria-busy", "true");
    const label = submitButton.querySelector("span");
    if (label) {
      label.textContent =
        form.querySelector('[name="action"]')?.value === "login"
          ? "Signing in…"
          : "Please wait…";
    }
  });
});

const chatNavigationLink = document.querySelector("[data-chat-notifications]");
const chatToast = document.querySelector("[data-chat-toast]");
if (chatNavigationLink instanceof HTMLAnchorElement) {
  const currentUserId = Number(chatNavigationLink.dataset.chatUserId);
  const activeContactId = Number(chatNavigationLink.dataset.chatContactId) || 0;
  let lastMessageId = Number(chatNavigationLink.dataset.chatLastMessageId) || 0;
  let pollInProgress = false;
  let toastTimer;
  let toastSequence = 0;
  let initialUnreadThreads = [];
  try {
    initialUnreadThreads = JSON.parse(chatNavigationLink.dataset.chatInitialUnreads || "[]");
  } catch (error) {
    console.error("Could not read initial chat notifications.", error);
  }
  const latestSeenByContact = new Map(
    initialUnreadThreads.map((thread) => [
      Number(thread.contact_id),
      Number(thread.latest_message_id),
    ]),
  );

  const setBadge = (badge, count) => {
    badge.textContent = String(count);
    badge.hidden = count <= 0;
    badge.setAttribute("aria-label", `${count} unread message${count === 1 ? "" : "s"}`);
  };

  const reorderChatContacts = () => {
    const contactList = document.querySelector(".office-chat-contacts ul");
    if (!(contactList instanceof HTMLUListElement)) return;
    const items = Array.from(contactList.children);
    const originalPositions = new Map(items.map((item, index) => [item, index]));
    items.sort((left, right) => {
      const leftLink = left.querySelector("[data-chat-contact-id]");
      const rightLink = right.querySelector("[data-chat-contact-id]");
      const leftLatest = Number(leftLink?.dataset.chatLatestMessageId) || 0;
      const rightLatest = Number(rightLink?.dataset.chatLatestMessageId) || 0;
      return rightLatest - leftLatest || originalPositions.get(left) - originalPositions.get(right);
    });
    items.forEach((item) => contactList.append(item));
  };

  const updateContactLatestMessage = (contactId, messageId) => {
    const contactLink = Array.from(
      document.querySelectorAll(".office-chat-contacts [data-chat-contact-id]"),
    ).find((link) => Number(link.dataset.chatContactId) === contactId);
    if (!(contactLink instanceof HTMLAnchorElement)) return;
    const latestMessageId = Number(contactLink.dataset.chatLatestMessageId) || 0;
    contactLink.dataset.chatLatestMessageId = String(Math.max(latestMessageId, messageId));
    reorderChatContacts();
  };

  const updateUnreadBadges = (threads) => {
    const unreadByContact = new Map();
    let totalUnread = 0;
    threads.forEach((thread) => {
      const contactId = Number(thread.contact_id);
      const count = Number(thread.unread_count);
      unreadByContact.set(contactId, count);
      totalUnread += count;
    });

    document.querySelectorAll("[data-chat-unread-badge]").forEach((badge) => {
      setBadge(badge, totalUnread);
    });
    document.querySelectorAll(".office-chat-contacts [data-chat-contact-id]").forEach((contactLink) => {
      const contactId = Number(contactLink.dataset.chatContactId);
      let badge = contactLink.querySelector("[data-chat-contact-unread-badge]");
      const count = unreadByContact.get(contactId) || 0;
      if (!badge && count > 0) {
        badge = document.createElement("span");
        badge.className = "chat-unread-badge chat-contact-unread-badge";
        badge.dataset.chatContactUnreadBadge = String(contactId);
        contactLink.append(badge);
      }
      if (badge instanceof HTMLElement) setBadge(badge, count);
    });
  };

  const showChatToast = (contactId, officeLabel, username) => {
    if (!(chatToast instanceof HTMLAnchorElement)) return;
    const target = new URL("index.php?chat=1", window.location.href);
    target.searchParams.set("with", String(contactId));
    chatToast.href = target.href;
    chatToast.textContent = `New message from ${officeLabel} (${username})`;
    chatToast.hidden = false;
    toastSequence += 1;
    const sequence = toastSequence;
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => {
      if (sequence === toastSequence) chatToast.hidden = true;
    }, 8000);
  };

  const chatTimeFormatter = new Intl.DateTimeFormat("en-PH", {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone: "Asia/Manila",
  });

  const renderChatMessage = (message) => {
    const messageList = document.querySelector("[data-chat-messages]");
    if (!(messageList instanceof HTMLOListElement)) return;
    messageList.querySelector(".office-chat-no-messages")?.remove();

    const item = document.createElement("li");
    const senderId = Number(message.sender_id);
    item.className = `office-chat-message${senderId === currentUserId ? " office-chat-message-own" : ""}`;
    const body = document.createElement("p");
    body.textContent = String(message.message_text || "");
    const time = document.createElement("time");
    const sentAt = new Date(`${String(message.sent_at).replace(" ", "T")}Z`);
    if (!Number.isNaN(sentAt.getTime())) {
      time.dateTime = sentAt.toISOString();
      time.textContent = chatTimeFormatter.format(sentAt);
    } else {
      time.textContent = String(message.sent_at || "");
    }
    item.append(body, time);
    messageList.append(item);
    messageList.scrollTop = messageList.scrollHeight;
  };

  const pollChatNotifications = async () => {
    if (pollInProgress || document.hidden) return;
    pollInProgress = true;
    try {
      const endpoint = new URL(chatNavigationLink.dataset.chatEndpoint, window.location.href);
      if (activeContactId > 0) {
        endpoint.searchParams.set("with", String(activeContactId));
        endpoint.searchParams.set("after", String(lastMessageId));
      }
      const response = await fetch(endpoint, {
        credentials: "same-origin",
        cache: "no-store",
        headers: { Accept: "application/json" },
      });
      if (!response.ok) throw new Error(`Chat notifications returned HTTP ${response.status}.`);
      const result = await response.json();
      const newMessages = Array.isArray(result.new_messages) ? result.new_messages : [];
      newMessages.forEach((message) => {
        renderChatMessage(message);
        const messageId = Number(message.id);
        if (messageId > lastMessageId) lastMessageId = messageId;
        if (Number(message.sender_id) !== currentUserId) {
          const contactId = Number(message.sender_id);
          latestSeenByContact.set(contactId, messageId);
          showChatToast(contactId, String(message.sender_office), String(message.sender_username));
        }
        const contactId = Number(message.sender_id) === currentUserId
          ? Number(message.recipient_id)
          : Number(message.sender_id);
        updateContactLatestMessage(contactId, messageId);
      });
      chatNavigationLink.dataset.chatLastMessageId = String(lastMessageId);

      const unreadThreads = Array.isArray(result.unread_threads) ? result.unread_threads : [];
      unreadThreads.forEach((thread) => {
        const contactId = Number(thread.contact_id);
        const latestMessageId = Number(thread.latest_message_id);
        updateContactLatestMessage(contactId, latestMessageId);
        if (latestMessageId > (latestSeenByContact.get(contactId) || 0)) {
          showChatToast(
            contactId,
            String(thread.office_label),
            String(thread.username),
          );
        }
        latestSeenByContact.set(contactId, latestMessageId);
      });
      updateUnreadBadges(unreadThreads);
    } catch (error) {
      console.error("Could not refresh chat notifications.", error);
    } finally {
      pollInProgress = false;
    }
  };

  window.setInterval(pollChatNotifications, 8000);
  void pollChatNotifications();
}
