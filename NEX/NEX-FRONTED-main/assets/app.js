const toast = document.getElementById("toast");
let toastTimer;

function showToast(message) {
  if (!toast) return;
  toast.textContent = message;
  toast.classList.add("show");
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.classList.remove("show"), 1800);
}

document.querySelectorAll(".filter").forEach((button) => {
  button.addEventListener("click", () => {
    const group = button.closest("[data-filter-group]");
    const filterScope = group || button.parentElement;
    filterScope.querySelectorAll(".filter").forEach((item) => item.classList.remove("active"));
    button.classList.add("active");

    if (group?.dataset.filterGroup === "talent") {
      filterTalentCards();
      return;
    }

    if (button.dataset.filter) {
      showToast(`${button.textContent.trim()} selected`);
    }
  });
});

const creatorSearch = document.getElementById("creatorSearch");
const talentCards = Array.from(document.querySelectorAll("[data-talent-card]"));
const talentFilters = document.querySelector('[data-filter-group="talent"]');

function filterTalentCards() {
  if (!talentCards.length) return;
  const activeFilter = talentFilters?.querySelector(".filter.active")?.dataset.filter || "all";
  const query = creatorSearch?.value.trim().toLowerCase() || "";
  let visibleCount = 0;

  talentCards.forEach((card) => {
    const matchesCategory = activeFilter === "all" || card.dataset.category === activeFilter;
    const matchesSearch = !query || card.dataset.search.includes(query);
    const visible = matchesCategory && matchesSearch;
    card.hidden = !visible;
    if (visible) visibleCount += 1;
  });

  const emptyMessage = document.getElementById("searchEmpty");
  if (emptyMessage) emptyMessage.hidden = visibleCount > 0;
}

creatorSearch?.addEventListener("input", filterTalentCards);
document.addEventListener("keydown", (event) => {
  if (event.key === "/" && !event.ctrlKey && !event.metaKey && !event.altKey) {
    const target = event.target;
    if (target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement || target.isContentEditable) return;
    event.preventDefault();
    creatorSearch?.focus();
  }
  if (event.key === "Escape" && document.activeElement === creatorSearch && creatorSearch) {
    creatorSearch.value = "";
    filterTalentCards();
    creatorSearch.blur();
  }
});

document.querySelectorAll("[data-header-search]").forEach((button) => {
  button.addEventListener("click", () => {
    if (!creatorSearch && window.location.pathname.endsWith("index.php")) {
      return;
    }
    if (creatorSearch) {
      creatorSearch.scrollIntoView({ behavior: "smooth", block: "center" });
      window.setTimeout(() => creatorSearch.focus(), 250);
    } else {
      window.location.href = "index.php#creatorSearch";
    }
  });
});

document.querySelectorAll("[data-open-payout]").forEach((button) => {
  button.addEventListener("click", () => {
    const payoutPanel = document.getElementById("payoutPanel");
    const topupPanel = document.getElementById("topupPanel");
    if (topupPanel) topupPanel.hidden = true;
    if (payoutPanel) {
      payoutPanel.hidden = false;
      payoutPanel.scrollIntoView({ behavior: "smooth", block: "center" });
    }
  });
});

document.querySelectorAll("[data-open-topup]").forEach((button) => {
  button.addEventListener("click", () => {
    const topupPanel = document.getElementById("topupPanel");
    const payoutPanel = document.getElementById("payoutPanel");
    if (payoutPanel) payoutPanel.hidden = true;
    if (topupPanel) {
      topupPanel.hidden = false;
      topupPanel.scrollIntoView({ behavior: "smooth", block: "center" });
    }
  });
});

async function submitWalletForm(form, apiUrl, successMessage) {
  const submitButton = form.querySelector('[type="submit"]');
  if (submitButton) submitButton.disabled = true;
  try {
    const response = await fetch(apiUrl, {
      method: "POST",
      body: new FormData(form),
      headers: { "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content || "" },
    });
    const data = await response.json();
    if (!response.ok || !data.ok) {
      showToast(data.error || "Request could not be completed");
      return;
    }
    showToast(data.message || successMessage);
    if (data.balance_minor !== undefined) {
      const balance = document.getElementById("walletBalance");
      if (balance) balance.textContent = `$${(data.balance_minor / 100).toFixed(2)}`;
    }
  } catch (_error) {
    showToast("Could not reach the wallet service");
  } finally {
    if (submitButton) submitButton.disabled = false;
  }
}

const payoutForm = document.getElementById("payoutForm");
payoutForm?.addEventListener("submit", (event) => {
  event.preventDefault();
  submitWalletForm(payoutForm, "api/payout.php", "Payout request submitted");
});

const topupForm = document.getElementById("topupForm");
topupForm?.addEventListener("submit", (event) => {
  event.preventDefault();
  submitWalletForm(topupForm, "api/topup.php", "Wallet topped up");
});

if ("EventSource" in window) {
  try {
    const liveStream = new EventSource("api/live.php");
    liveStream.addEventListener("nex-live", (event) => {
      const data = JSON.parse(event.data);
      const liveStats = document.querySelectorAll(".pulse-stats strong");
      if (liveStats[0] && data.live_competitions !== undefined) {
        liveStats[0].textContent = String(data.live_competitions);
      }
    });
  } catch (_error) {
    // The REST pages remain usable when live streaming is unavailable.
  }
}

document.querySelectorAll("[data-toast]").forEach((button) => {
  button.addEventListener("click", () => showToast(`${button.dataset.toast} opened`));
});

document.querySelectorAll("[data-refresh-ranks]").forEach((button) => {
  button.addEventListener("click", () => {
    button.disabled = true;
    button.textContent = "Refreshing...";
    window.location.reload();
  });
});

document.querySelectorAll("[data-countdown]").forEach((countdown) => {
  const end = Number(countdown.dataset.countdown) * 1000;
  const updateCountdown = () => {
    const remaining = Math.max(0, end - Date.now());
    if (!remaining) {
      countdown.textContent = "Closing now";
      return;
    }
    const hours = Math.floor(remaining / 3600000);
    const minutes = Math.floor((remaining % 3600000) / 60000);
    const seconds = Math.floor((remaining % 60000) / 1000);
    countdown.textContent = hours
      ? `${hours}h ${minutes}m left`
      : `${minutes}m ${String(seconds).padStart(2, "0")}s left`;
  };
  updateCountdown();
  window.setInterval(updateCountdown, 1000);
});

const voteButton = document.getElementById("voteButton");
let voted = false;

if (voteButton) {
  voteButton.addEventListener("click", async () => {
    if (voted) {
      showToast("Vote already locked in");
      return;
    }
    const form = new FormData();
    form.set("entry_id", voteButton.dataset.entryId || "2");
    form.set("user_id", "1");

    try {
      const response = await fetch("api/vote.php", {
        method: "POST",
        body: form,
        headers: {
          "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content || "",
        },
      });
      const data = await response.json();
      if (!response.ok || !data.ok) {
        showToast(data.error || "Vote could not be saved");
        return;
      }
      voted = true;
      voteButton.textContent = "VOTED";
      voteButton.style.background = "linear-gradient(135deg, #00e5a8, #00b8d4)";
      voteButton.style.color = "#09251f";
      document.getElementById("votes").textContent =
        `${(data.vote_count / 1000).toFixed(3)}K votes`;
      document.getElementById("rank").textContent = `#${data.rank_position}`;
      document.getElementById("rankText").textContent =
        `Rank #${data.rank_position} · Vote locked in`;
      const todayVotes = document.getElementById("votesToday");
      if (todayVotes) {
        todayVotes.textContent = (Number(todayVotes.dataset.value) + 1).toLocaleString();
        todayVotes.dataset.value = String(Number(todayVotes.dataset.value) + 1);
      }
      showToast(data.message);
    } catch (_error) {
      showToast("Could not reach the backend");
    }
  });
}

