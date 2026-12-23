{{-- Security card shared by the lecturer and student profile pages --}}
      <section class="profile-card" id="security">
        <div class="profile-card-header">
          <div>
            <h2>Security</h2>
            <p class="card-subtitle">Manage your account password.</p>
          </div>
        </div>

        @if (session('password_status'))
          <p class="profile-alert success" role="status">✓ {{ session('password_status') }}</p>
        @endif

        <div class="password-view" id="password-view" @if ($editPassword) hidden @endif>
          <div>
            <span class="info-label">Password</span>
            <p class="password-dots">••••••••••</p>
            <p class="password-meta">{{ $user->password_changed_at ? 'Last changed ' . $user->password_changed_at->diffForHumans() : 'Never changed' }}</p>
          </div>
          <button type="button" class="outline-button" id="change-password-btn">Change password</button>
        </div>

        <form id="password-edit-form" method="POST" action="{{ route('profile.password') }}" @unless ($editPassword) hidden @endunless>
          @csrf
          @method('PUT')
          <div class="form-grid">
            <div class="form-field">
              <label for="current-password">Current password</label>
              <div class="password-field-wrap"><input id="current-password" name="current_password" type="password" autocomplete="current-password" required><button type="button" class="password-toggle-btn" data-target="current-password" aria-label="Show password">Show</button></div>
              @error('current_password', 'password') <span class="field-error">{{ $message }}</span> @enderror
            </div>
          </div>
          <div class="form-grid">
            <div class="form-field">
              <label for="new-password">New password</label>
              <div class="password-field-wrap"><input id="new-password" name="password" type="password" autocomplete="new-password" required minlength="8"><button type="button" class="password-toggle-btn" data-target="new-password" aria-label="Show password">Show</button></div>
              @error('password', 'password') <span class="field-error">{{ $message }}</span> @enderror
            </div>
            <div class="form-field">
              <label for="confirm-password">Confirm new password</label>
              <div class="password-field-wrap"><input id="confirm-password" name="password_confirmation" type="password" autocomplete="new-password" required><button type="button" class="password-toggle-btn" data-target="confirm-password" aria-label="Show password">Show</button></div>
            </div>
          </div>
          <ul class="password-checklist" id="password-checklist" aria-live="polite">
            <li data-rule="length">At least 8 characters</li>
            <li data-rule="upper">One uppercase letter (A–Z)</li>
            <li data-rule="lower">One lowercase letter (a–z)</li>
            <li data-rule="number">One number (0–9)</li>
            <li data-rule="symbol">One symbol (e.g. ! @ # $ %)</li>
            <li data-rule="match">Both new passwords match</li>
          </ul>
          <p class="password-meta">It must also be different from your current password. You'll stay signed in here; any other devices signed in to your account will be signed out.</p>
          <div class="form-actions">
            <button type="submit" class="primary-button">Update password</button>
            <button type="button" class="outline-button" id="cancel-password-edit-btn">Cancel</button>
          </div>
        </form>
      </section>
