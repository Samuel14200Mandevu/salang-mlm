<style>
.users-filter-menu {
    position: absolute;
    right: 0;
    top: calc(100% + 0.35rem);
    min-width: 12.5rem;
    max-height: min(70vh, 28rem);
    overflow-y: auto;
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 0.65rem;
    box-shadow: 0 10px 28px rgba(0, 0, 0, 0.12);
    padding: 0.35rem;
    z-index: 40;
}
.users-filter-menu a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.5rem 0.65rem;
    border-radius: 0.45rem;
    font-size: 0.8125rem;
    color: var(--text-primary);
    text-decoration: none;
}
.users-filter-menu a:hover { background: var(--bg-secondary); }
.users-filter-menu a.is-active {
    background: color-mix(in srgb, var(--primary) 12%, transparent);
    color: var(--primary);
    font-weight: 600;
}
.users-filter-menu .filter-count {
    font-size: 0.65rem;
    font-weight: 700;
    color: var(--text-tertiary);
}
.users-filter-menu a.is-active .filter-count { color: var(--primary); }
.products-filter-sep {
    margin: 0.35rem 0.35rem 0.15rem;
    padding-top: 0.4rem;
    border-top: 1px solid var(--border-light);
    font-size: 0.65rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-tertiary);
}
.products-filter-sep:first-child {
    margin-top: 0;
    padding-top: 0.15rem;
    border-top: 0;
}

/* Comme catalogue produits : filtre + recherche regroupés, puis boutons */
.admin-app .pharmacy-header-tools {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex: 0 0 auto;
}
.admin-app .pharmacy-header-search.header-search {
    width: 11.5rem;
    max-width: 11.5rem;
    flex: 0 0 11.5rem;
}
.admin-app .pharmacy-header-search .search-wrapper,
.admin-app .pharmacy-header-search .search-input {
    width: 100%;
    max-width: 100%;
}
@media (min-width: 1024px) {
    .admin-app .pharmacy-header-search.header-search {
        width: 14rem;
        max-width: 14rem;
        flex-basis: 14rem;
    }
}
</style>

