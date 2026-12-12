document.addEventListener("DOMContentLoaded", () => {
    const sidebar = document.querySelector("[data-dashboard-sidebar]");
    const toggle = document.querySelector("[data-sidebar-toggle]");
    const mobileToggle = document.querySelector("[data-mobile-sidebar-toggle]");

    if (!sidebar) {
        return;
    }

    const desktopViewport = window.matchMedia("(min-width: 768px)");

    if (toggle) {
        const collapsed = document.documentElement.classList.contains("sidebar-collapsed");

        const setCollapsed = (isCollapsed) => {
            document.documentElement.classList.toggle("sidebar-collapsed", isCollapsed);
            toggle.setAttribute("aria-expanded", String(!isCollapsed));
            toggle.setAttribute("aria-label", isCollapsed ? "Expand sidebar" : "Collapse sidebar");
            toggle.setAttribute("title", isCollapsed ? "Expand sidebar" : "Collapse sidebar");

            try {
                localStorage.setItem("cwc-dashboard-sidebar-collapsed", String(isCollapsed));
            } catch (error) {
                console.warn("Could not save dashboard sidebar preference.", error);
            }
        };

        setCollapsed(collapsed);

        toggle.addEventListener("click", () => {
            if (desktopViewport.matches) {
                setCollapsed(!document.documentElement.classList.contains("sidebar-collapsed"));
            } else {
                setMobileOpen(false);
            }
        });
    }

    if (mobileToggle) {
        const backdrop = document.createElement("button");
        backdrop.type = "button";
        backdrop.className = "dashboard-sidebar-backdrop";
        backdrop.setAttribute("aria-label", "Close navigation menu");
        backdrop.setAttribute("aria-hidden", "true");
        document.body.append(backdrop);

        const setMobileOpen = (isOpen) => {
            const shouldOpen = isOpen && !desktopViewport.matches;
            document.documentElement.classList.toggle("mobile-sidebar-open", shouldOpen);
            mobileToggle.setAttribute("aria-expanded", String(shouldOpen));
            mobileToggle.setAttribute(
                "aria-label",
                shouldOpen ? "Close navigation menu" : "Open navigation menu"
            );
            if (toggle && !desktopViewport.matches) {
                toggle.setAttribute("aria-expanded", String(shouldOpen));
                toggle.setAttribute(
                    "aria-label",
                    shouldOpen ? "Close navigation menu" : "Open navigation menu"
                );
                toggle.setAttribute(
                    "title",
                    shouldOpen ? "Close navigation menu" : "Open navigation menu"
                );
            }
            backdrop.setAttribute("aria-hidden", String(!shouldOpen));
        };

        mobileToggle.addEventListener("click", () => {
            setMobileOpen(!document.documentElement.classList.contains("mobile-sidebar-open"));
        });
        backdrop.addEventListener("click", () => setMobileOpen(false));
        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && document.documentElement.classList.contains("mobile-sidebar-open")) {
                setMobileOpen(false);
                mobileToggle.focus();
            }
        });
        desktopViewport.addEventListener("change", (event) => {
            if (event.matches) {
                setMobileOpen(false);
            }
        });
        setMobileOpen(false);
    }
});
