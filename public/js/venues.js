// Saved venues page: "Use my location" fills a row's latitude/longitude,
// and deleting asks for confirmation in a dialog.

const WARN_ACCURACY = Number(document.querySelector('#venues-config').dataset.warnAccuracy || 100);

document.querySelectorAll('.capture-btn').forEach((button) => {
  button.addEventListener('click', () => {
    const row = button.closest('.venue-row');
    const note = row.querySelector('.capture-note');
    const latInput = row.querySelector('input[name="latitude"]');
    const lngInput = row.querySelector('input[name="longitude"]');

    const show = (text, warn = false) => {
      note.textContent = text;
      note.classList.toggle('warn', warn);
      note.hidden = false;
    };

    if (!window.isSecureContext || !('geolocation' in navigator)) {
      show('Location is only available on https:// pages with a supported browser. Enter the coordinates manually instead.', true);
      return;
    }

    button.disabled = true;
    show('Getting your location…');
    navigator.geolocation.getCurrentPosition(
      ({ coords }) => {
        latInput.value = coords.latitude.toFixed(7);
        lngInput.value = coords.longitude.toFixed(7);
        const acc = Math.round(coords.accuracy);
        show(acc > WARN_ACCURACY
          ? `Captured, but imprecise (±${acc} m). Laptops estimate location from Wi-Fi — a phone in the room is more accurate. Remember to click Save.`
          : `Captured (±${acc} m). Remember to click Save.`, acc > WARN_ACCURACY);
        button.disabled = false;
      },
      () => {
        show('Could not get your location. Allow location access, or enter the coordinates manually.', true);
        button.disabled = false;
      },
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
    );
  });
});

// Delete: confirmation dialog before the hidden delete form is submitted
const deleteDialog = document.querySelector('#venue-delete-dialog');
let pendingForm = null;

document.querySelectorAll('.delete-btn').forEach((button) => {
  button.addEventListener('click', () => {
    pendingForm = document.getElementById(button.dataset.form);
    const used = Number(button.dataset.sessions || 0);
    deleteDialog.querySelector('[data-slot="name"]').textContent = button.dataset.name;
    deleteDialog.querySelector('[data-slot="note"]').textContent = used > 0
      ? `This venue is used by ${used} session${used === 1 ? '' : 's'}. They keep their saved room name and location, but upcoming classes will no longer update if you later change this venue. This can't be undone.`
      : "This venue isn't used by any session. This can't be undone.";
    deleteDialog.showModal();
  });
});

deleteDialog.querySelector('[data-close]').addEventListener('click', () => deleteDialog.close());
deleteDialog.querySelector('[data-confirm]').addEventListener('click', () => {
  if (pendingForm) pendingForm.submit();
});
// Click on the dark background closes the dialog
deleteDialog.addEventListener('click', (event) => {
  if (event.target === deleteDialog) deleteDialog.close();
});
