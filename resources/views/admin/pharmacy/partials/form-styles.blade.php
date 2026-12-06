<style>
.pharmacy-form .form-section {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    padding: 1.25rem;
    margin-bottom: 1.25rem;
}
.pharmacy-form .form-section-title {
    font-size: 0.938rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 1rem;
    padding-bottom: 0.5rem;
    border-bottom: 1px solid var(--border-color);
    display: flex;
    align-items: center;
    gap: 0.5rem;
}
.pharmacy-form .form-section-title svg {
    width: 1.25rem;
    height: 1.25rem;
    color: var(--primary-navy);
    flex-shrink: 0;
}
.pharmacy-form .form-group {
    margin-bottom: 1rem;
}
.pharmacy-form .form-group:last-child {
    margin-bottom: 0;
}
.pharmacy-form .form-group label {
    display: block;
    font-size: 0.813rem;
    font-weight: 600;
    color: var(--text-secondary);
    margin-bottom: 0.25rem;
}
.pharmacy-form .form-group label .required {
    color: var(--danger);
}
.pharmacy-form .form-group .form-control {
    width: 100%;
    padding: 0.5rem 0.75rem;
    border: 1px solid var(--border-color);
    border-radius: 6px;
    background: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.875rem;
    transition: border-color 0.15s ease;
    outline: none;
}
.pharmacy-form .form-group .form-control:focus {
    border-color: var(--primary-navy);
}
.pharmacy-form .form-group .form-control.is-invalid,
.pharmacy-form .form-group .form-control.form-control-error {
    border-color: var(--danger);
}
.pharmacy-form .form-group .invalid-feedback,
.pharmacy-form .form-group .field-error {
    display: block;
    margin-top: 0.25rem;
    font-size: 0.75rem;
    color: var(--danger);
}
.pharmacy-form .form-group .help-text {
    display: block;
    font-size: 0.75rem;
    color: var(--text-tertiary);
    margin-top: 0.25rem;
}
.pharmacy-form .form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
}
.pharmacy-form .btn-submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    width: 100%;
    padding: 0.75rem 1.25rem;
    border: 0;
    border-radius: 8px;
    background: var(--primary-navy);
    color: #fff;
    font-size: 0.938rem;
    font-weight: 700;
    cursor: pointer;
    transition: opacity 0.15s ease;
}
.pharmacy-form .btn-submit:hover { opacity: 0.92; }
.pharmacy-form .btn-submit:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}
.pharmacy-form .btn-submit-secondary {
    background: transparent;
    color: var(--primary-navy);
    border: 1px solid var(--border-color);
}
.pharmacy-form .btn-submit-secondary:hover {
    background: var(--bg-secondary);
    opacity: 1;
}
@media (max-width: 639px) {
    .pharmacy-form .form-row {
        grid-template-columns: 1fr;
    }
    .pharmacy-form .form-section {
        padding: 1rem;
    }
}
</style>
