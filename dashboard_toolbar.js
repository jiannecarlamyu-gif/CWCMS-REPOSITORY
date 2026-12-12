document.addEventListener("DOMContentLoaded", () => {
    document.querySelectorAll("[data-confirm-document-delete]").forEach((form) => {
        form.addEventListener("submit", (event) => {
            if (!window.confirm("Delete this uploaded document? This cannot be undone.")) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll("[data-patient-autocomplete]").forEach((autocomplete) => {
        const input = autocomplete.querySelector("[data-patient-autocomplete-input]");
        const selectedValue = autocomplete.querySelector("[data-patient-autocomplete-value]");
        const resultsList = autocomplete.querySelector("[data-patient-autocomplete-results]");
        const sourceId = autocomplete.getAttribute("data-patient-autocomplete-source");
        const source = sourceId ? document.getElementById(sourceId) : null;
        if (
            !(input instanceof HTMLInputElement) ||
            !(selectedValue instanceof HTMLInputElement) ||
            !(resultsList instanceof HTMLElement) ||
            !(source instanceof HTMLSelectElement)
        ) {
            return;
        }

        const options = [...source.options].filter((option) => option.value !== "");
        const closeResults = () => {
            resultsList.hidden = true;
            input.setAttribute("aria-expanded", "false");
        };
        const showMessage = (message) => {
            const item = document.createElement("span");
            item.className = "block px-3 py-2 text-sm font-normal text-slate-500";
            item.textContent = message;
            resultsList.append(item);
        };

        input.addEventListener("input", () => {
            selectedValue.value = "";
            input.setCustomValidity("");
            resultsList.replaceChildren();

            const query = input.value.trim().toLocaleLowerCase();
            if (query === "") {
                closeResults();
                return;
            }

            const matches = options.filter((option) => {
                const searchableText = `${option.textContent || ""} ${option.value}`.toLocaleLowerCase();
                return searchableText.includes(query);
            });
            resultsList.hidden = false;
            input.setAttribute("aria-expanded", "true");

            if (matches.length === 0) {
                showMessage("No patients match that search.");
                return;
            }

            matches.slice(0, 8).forEach((option) => {
                const result = document.createElement("button");
                result.type = "button";
                result.setAttribute("role", "option");
                result.className = "block w-full rounded-md px-3 py-2 text-left text-sm font-normal text-slate-700 hover:bg-emerald-50 focus:bg-emerald-50 focus:outline-none";
                result.textContent = option.textContent;
                result.addEventListener("mousedown", (event) => event.preventDefault());
                result.addEventListener("click", () => {
                    input.value = option.textContent.trim();
                    selectedValue.value = option.value;
                    input.setCustomValidity("");
                    closeResults();
                });
                resultsList.append(result);
            });

            if (matches.length > 8) {
                showMessage(`Showing 8 of ${matches.length} matches. Refine your search.`);
            }
        });

        input.addEventListener("keydown", (event) => {
            if (event.key === "Escape") {
                closeResults();
            } else if (event.key === "ArrowDown") {
                const firstResult = resultsList.querySelector("button");
                if (firstResult) {
                    event.preventDefault();
                    firstResult.focus();
                }
            }
        });

        autocomplete.closest("form").addEventListener("submit", (event) => {
            if (selectedValue.value === "") {
                event.preventDefault();
                input.setCustomValidity("Choose a patient from the search results.");
                input.reportValidity();
            }
        });

        document.addEventListener("click", (event) => {
            if (!autocomplete.contains(event.target)) {
                closeResults();
            }
        });
    });

    const accountDialog = document.getElementById("create-account-dialog");
    if (accountDialog instanceof HTMLDialogElement) {
        accountDialog.addEventListener("click", (event) => {
            if (event.target === accountDialog) {
                accountDialog.close();
            }
        });

        if (accountDialog.hasAttribute("data-open-on-load")) {
            accountDialog.showModal();
        }
    }

    const searchInput = document.getElementById("dashboard-search");
    const searchResults = document.getElementById("dashboard-search-results");
    const notificationDetails = document.querySelector("[data-notification-menu]");
    const profileDetails = document.querySelector("[data-profile-menu]");
    const markReadForm = document.querySelector("[data-mark-notifications]");
    let searchTimer = null;
    let searchRequest = null;

    if (searchInput && searchResults) {
        const closeSearch = () => {
            searchResults.classList.add("hidden");
            searchInput.setAttribute("aria-expanded", "false");
        };

        const showMessage = (message) => {
            searchResults.replaceChildren();
            const item = document.createElement("p");
            item.className = "px-4 py-3 text-sm text-slate-500";
            item.setAttribute("role", "status");
            item.textContent = message;
            searchResults.append(item);
            searchResults.classList.remove("hidden");
            searchInput.setAttribute("aria-expanded", "true");
        };

        const renderResults = (results) => {
            searchResults.replaceChildren();
            if (results.length === 0) {
                showMessage("No matching patients, appointments, programs, or records.");
                return;
            }

            const list = document.createElement("ul");
            list.className = "divide-y divide-slate-100";
            list.setAttribute("role", "presentation");
            results.forEach((result) => {
                const item = document.createElement("li");
                const link = document.createElement("a");
                link.href = result.url;
                link.className = "block px-4 py-3 transition hover:bg-teal-50 focus:bg-teal-50 focus:outline-none";
                link.setAttribute("role", "option");

                const type = document.createElement("span");
                type.className = "block text-[11px] font-semibold uppercase tracking-wide text-teal-700";
                type.textContent = result.type;

                const title = document.createElement("span");
                title.className = "mt-0.5 block break-words text-sm font-semibold text-slate-800";
                title.textContent = result.title;

                link.append(type, title);
                if (result.detail) {
                    const detail = document.createElement("span");
                    detail.className = "mt-1 block break-words text-xs leading-5 text-slate-500";
                    detail.textContent = result.detail;
                    link.append(detail);
                }

                link.addEventListener("click", closeSearch);
                item.append(link);
                list.append(item);
            });
            searchResults.append(list);
            searchResults.classList.remove("hidden");
            searchInput.setAttribute("aria-expanded", "true");
        };

        searchInput.addEventListener("input", () => {
            const query = searchInput.value.trim();
            window.clearTimeout(searchTimer);
            if (searchRequest) {
                searchRequest.abort();
            }
            if (query.length < 2) {
                closeSearch();
                return;
            }

            searchTimer = window.setTimeout(async () => {
                searchRequest = new AbortController();
                showMessage("Searching...");
                try {
                    const url = new URL(searchInput.dataset.searchUrl, window.location.href);
                    url.searchParams.set("q", query);
                    const response = await fetch(url, {
                        headers: { Accept: "application/json" },
                        credentials: "same-origin",
                        signal: searchRequest.signal,
                    });
                    const payload = await response.json();
                    if (!response.ok) {
                        throw new Error(payload.error || "Search is temporarily unavailable.");
                    }
                    renderResults(Array.isArray(payload.results) ? payload.results : []);
                } catch (error) {
                    if (error.name !== "AbortError") {
                        showMessage(error.message || "Search is temporarily unavailable. Please try again.");
                    }
                }
            }, 250);
        });

        searchInput.addEventListener("keydown", (event) => {
            if (event.key === "Escape") {
                closeSearch();
                searchInput.blur();
                return;
            }
            if (event.key !== "ArrowDown" && event.key !== "ArrowUp") {
                return;
            }
            const options = [...searchResults.querySelectorAll('a[role="option"]')];
            if (options.length === 0) {
                return;
            }
            event.preventDefault();
            options[event.key === "ArrowDown" ? 0 : options.length - 1].focus();
        });

        document.addEventListener("click", (event) => {
            if (!searchResults.contains(event.target) && event.target !== searchInput) {
                closeSearch();
            }
        });
    }

    if (markReadForm) {
        markReadForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            const button = markReadForm.querySelector("button[type='submit']");
            const feedback = document.querySelector("[data-notification-feedback]");
            if (button) {
                button.disabled = true;
                button.textContent = "Saving...";
            }

            try {
                const response = await fetch(markReadForm.action, {
                    method: "POST",
                    body: new FormData(markReadForm),
                    headers: {
                        Accept: "application/json",
                        "X-Requested-With": "XMLHttpRequest",
                    },
                    credentials: "same-origin",
                });
                const payload = await response.json();
                if (!response.ok || payload.success !== true) {
                    throw new Error(payload.error || "Unable to update notifications. Please try again.");
                }

                document.querySelectorAll("[data-unread-indicator]").forEach((indicator) => indicator.remove());
                document.querySelectorAll("[data-notification-item]").forEach((item) => {
                    item.classList.remove("bg-red-50/40", "bg-red-50/50");
                    item.classList.add("bg-white");
                    const message = item.querySelector("[data-notification-message]");
                    if (message) {
                        message.classList.remove("font-semibold", "text-slate-800");
                        message.classList.add("text-slate-700");
                    }
                });
                const unreadSummary = document.querySelector("[data-unread-summary]");
                if (unreadSummary) {
                    unreadSummary.textContent = "You’re all caught up";
                }
                markReadForm.remove();
                if (feedback) {
                    feedback.classList.remove("hidden");
                    feedback.textContent = "All notifications marked as read.";
                }
            } catch (error) {
                if (feedback) {
                    feedback.classList.remove("hidden");
                    feedback.textContent = error.message || "Unable to update notifications. Please try again.";
                }
                if (button) {
                    button.disabled = false;
                    button.textContent = "Mark all read";
                }
            }
        });
    }

    if (notificationDetails) {
        document.addEventListener("click", (event) => {
            if (!notificationDetails.contains(event.target)) {
                notificationDetails.open = false;
            }
        });
    }

    if (profileDetails) {
        document.addEventListener("click", (event) => {
            if (!profileDetails.contains(event.target)) {
                profileDetails.open = false;
            }
        });
    }
});
