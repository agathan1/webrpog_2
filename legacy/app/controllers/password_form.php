<form method="post" class="password-change-form">
    <input type="hidden" name="csrf" value="<?=e(legacy_csrf_token())?>">
    <div class="password-field">
        <label for="old-password">Password lama</label>
        <input id="old-password" class="form-control" type="password" name="old_password" autocomplete="current-password" required>
    </div>
    <div class="password-field">
        <label for="new-password">Password baru</label>
        <input id="new-password" class="form-control" type="password" name="new_password" minlength="10" autocomplete="new-password" aria-describedby="password-guidance" required>
    </div>
    <div class="password-field">
        <label for="confirm-password">Konfirmasi password baru</label>
        <input id="confirm-password" class="form-control" type="password" name="confirm_password" minlength="10" autocomplete="new-password" required>
    </div>
    <small class="password-guidance" id="password-guidance">Gunakan minimal 10 karakter untuk password baru.</small>
    <button class="btn btn-green" type="submit">Simpan password baru <span aria-hidden="true">&rarr;</span></button>
</form>
