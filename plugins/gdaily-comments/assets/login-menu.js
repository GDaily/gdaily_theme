document.addEventListener("click", (event) => {
    document.querySelectorAll(".gdaily-telegram-choice[open]").forEach((menu) => {
        if (!menu.contains(event.target)) {
            menu.open = false;
        }
    });
});

document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") {
        return;
    }
    document.querySelectorAll(".gdaily-telegram-choice[open]").forEach((menu) => {
        const hadFocus = menu.contains(document.activeElement);
        menu.open = false;
        if (hadFocus) {
            menu.querySelector("summary").focus();
        }
    });
});
