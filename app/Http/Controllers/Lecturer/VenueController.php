<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Models\Venue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "Saved venues": the lecturer's own list of rooms and their GPS points. */
class VenueController extends Controller
{
    public function index(Request $request): View
    {
        return view('lecturer.venues', [
            'venues' => $request->user()->venues()->withCount('classSessions')->orderBy('name')->get(),
            'warnAccuracy' => config('attendance.location.warn_capture_accuracy'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $request->user()->venues()->create($data);

        return redirect()->route('lecturer.venues.index')->with('status', "Venue \"{$data['name']}\" saved.");
    }

    public function update(Request $request, Venue $venue): RedirectResponse
    {
        $this->authorizeOwner($request, $venue);
        $venue->update($this->validated($request, $venue));

        // Upcoming (scheduled) classes that use this venue take the new name AND location.
        $upcoming = $venue->classSessions()->where('status', 'scheduled')->update([
            'venue' => $venue->name,
            'venue_latitude' => $venue->latitude,
            'venue_longitude' => $venue->longitude,
        ]);

        $venue->classSessions()->where('status', 'open')->update(['venue' => $venue->name]);

        // Past (closed) sessions keep the name and location they were held with (attendance history).
        return redirect()->route('lecturer.venues.index')->with('status', sprintf(
            'Venue "%s" updated. %d upcoming %s now %s the new details; past sessions keep the location they were held at.',
            $venue->name, $upcoming, $upcoming === 1 ? 'class' : 'classes', $upcoming === 1 ? 'uses' : 'use',
        ));
    }

    public function destroy(Request $request, Venue $venue): RedirectResponse
    {
        $this->authorizeOwner($request, $venue);
        $name = $venue->name;
        $venue->delete(); // past sessions keep their own copy of the name and coordinates

        return redirect()->route('lecturer.venues.index')->with('status', "Venue \"{$name}\" deleted.");
    }

    private function validated(Request $request, ?Venue $venue = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100',
                Rule::unique('venues')->where('lecturer_id', $request->user()->id)->ignore($venue?->id)],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ], [
            'name.unique' => 'You already have a saved venue with this name.',
        ]);
    }

    private function authorizeOwner(Request $request, Venue $venue): void
    {
        abort_unless((int) $venue->lecturer_id === (int) $request->user()->id, 403);
    }
}
