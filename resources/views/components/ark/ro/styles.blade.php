<style>
    /* Loaded once, only when a live job card is rendered. No shell or Tabler resets. */
    .ark-job-ui.card {
        display: block;
        color: var(--ark-ink);
        background: var(--ark-surface);
        border: 1px solid var(--ark-divider);
        border-radius: var(--ark-radius);
        font-variant-numeric: tabular-nums;
    }
    .ark-job-ui .ark-job-ui__heading,
    .ark-job-ui .ark-job-ui__row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .5rem .75rem;
    }
    .ark-job-ui .ark-job-ui__heading,
    .ark-job-ui .ark-job-ui__row { padding: .625rem 1rem; }
    .ark-job-ui .ark-job-ui__heading {
        min-height: 44px;
        font-weight: 600;
        cursor: pointer;
        list-style: none;
        overflow-wrap: anywhere;
    }
    .ark-job-ui .ark-job-ui__heading::-webkit-details-marker { display: none; }
    .ark-job-ui .ark-job-ui__heading::before {
        content: "";
        width: .5rem;
        height: .5rem;
        border: solid var(--ark-primary);
        border-width: 0 2px 2px 0;
        transform: rotate(-45deg);
    }
    .ark-job-ui details[open] > summary::before { transform: rotate(45deg); }
    .ark-job-ui details { border-top: 1px solid var(--ark-divider); }
    .ark-job-ui details[open] > summary {
        color: var(--ark-primary);
        background: color-mix(in srgb, var(--ark-primary) 8%, var(--ark-surface));
        box-shadow: inset 3px 0 var(--ark-primary);
    }
    .ark-job-ui summary small { color: var(--ark-secondary); font-weight: 400; }
    .ark-job-ui .ark-job-ui__section { overflow-x: auto; }
    .ark-job-ui :focus-visible { outline: 2px solid var(--ark-focus); outline-offset: -2px; }
    .ark-job-ui__warning {
        margin: .75rem 1rem 0;
    }
    .ark-job-ui .ark-job-ui__note {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        margin-left: auto;
        color: #475569;
        font-size: .75rem;
        font-weight: 500;
        white-space: nowrap;
    }
    .ark-job-ui .ark-job-ui__note::before {
        content: "";
        flex: 0 0 auto;
        width: .4rem;
        height: .4rem;
        border-radius: 50%;
        background: #d97706;
    }
    .ark-job-ui .card-body,
    .ark-job-ui [data-ro-job-policies],
    .ark-job-ui [data-concern-status-controls] {
        max-width: 100%;
        min-width: 0;
    }
    .ark-job-ui [data-ro-job-policies] .btn-ghost-secondary {
        color: var(--ark-secondary);
        font-weight: 500;
    }
    .ark-job-ui [data-policy-override="1"] {
        font-weight: 600;
    }
    @media (max-width: 48rem) {
        .ark-job-ui .btn { min-height: 44px; }
        .ark-job-ui summary small { flex-basis: 100%; }
    }
</style>
