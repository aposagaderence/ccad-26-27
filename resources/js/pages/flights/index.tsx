import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

type FlightRecord = {
    id: number;
    flight_code: string;
    baggage_items_count: number;
};

type Props = {
    records: FlightRecord[];
};

const knownAirlines = [
    { code: 'PR', name: 'Philippine Airlines' },
    { code: '5J', name: 'Cebu Pacific' },
    { code: 'Z2', name: 'AirAsia Philippines' },
];

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Flights', href: '/flights' }];

export default function FlightsIndex({ records }: Props) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const { flash } = usePage<SharedData & { flash?: { success?: string } }>().props;
    const form = useForm({
        airline_code: '',
        flight_number: '',
        flight_code: '',
    });
    const deleteForm = useForm<Record<string, string>>({});

    const usedAirlineCodes = records.flatMap((record) => {
        const match = /^([A-Z0-9]{2})\s+[0-9]{1,4}$/i.exec(record.flight_code);
        return match ? [match[1].toUpperCase()] : [];
    });
    const airlineCodes = Array.from(new Set([...knownAirlines.map((airline) => airline.code), ...usedAirlineCodes]));

    const selectedAirlineCode = form.data.airline_code.trim().toUpperCase();
    const flightNumberOptions = Array.from(
        new Set(
            records.flatMap((record) => {
                const match = /^([A-Z0-9]{2})\s+([0-9]{1,4})$/i.exec(record.flight_code);
                return match?.[1].toUpperCase() === selectedAirlineCode ? [match[2]] : [];
            }),
        ),
    );

    function resetForm() {
        setEditingId(null);
        form.reset();
        form.clearErrors();
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const airlineCode = form.data.airline_code.trim().toUpperCase();
        const flightNumber = form.data.flight_number.trim();
        const flightCode = airlineCode || flightNumber ? `${airlineCode} ${flightNumber}`.trim() : form.data.flight_code;

        form.transform(() => ({ flight_code: flightCode }));

        const options = { onSuccess: resetForm };

        if (editingId) {
            form.put(route('flights.update', editingId), options);
        } else {
            form.post(route('flights.store'), options);
        }
    }

    function edit(flight: FlightRecord) {
        const match = /^([A-Z0-9]{2})\s+([0-9]{1,4})$/i.exec(flight.flight_code);
        setEditingId(flight.id);
        form.setData({
            airline_code: match?.[1].toUpperCase() ?? '',
            flight_number: match?.[2] ?? '',
            flight_code: flight.flight_code,
        });
        form.clearErrors();
    }

    function remove(flight: FlightRecord) {
        if (window.confirm(`Delete flight ${flight.flight_code}?`)) {
            deleteForm.delete(route('flights.destroy', flight.id));
        }
    }

    const previewCode =
        [form.data.airline_code.trim().toUpperCase(), form.data.flight_number.trim()].filter(Boolean).join(' ') ||
        form.data.flight_code ||
        '—';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Flights" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <header>
                    <h1 className="text-2xl font-semibold">Flights</h1>
                    <p className="text-muted-foreground text-sm">Manage flights serving the airport.</p>
                </header>

                {flash?.success && (
                    <p role="status" className="rounded-md border border-green-600/30 bg-green-600/10 p-3 text-sm">
                        {flash.success}
                    </p>
                )}

                {deleteForm.errors.delete && (
                    <p role="alert" className="border-destructive/30 bg-destructive/10 text-destructive rounded-md border p-3 text-sm">
                        {deleteForm.errors.delete}
                    </p>
                )}

                <form onSubmit={submit} className="grid gap-4 rounded-xl border p-4 md:grid-cols-2">
                    <h2 className="text-lg font-medium md:col-span-2">{editingId ? 'Update flight' : 'Add flight'}</h2>

                    <div className="grid gap-2">
                        <Label htmlFor="airline_code">Airline code</Label>
                        <Input
                            id="airline_code"
                            list="airline-code-options"
                            maxLength={2}
                            value={form.data.airline_code}
                            placeholder="PR"
                            onChange={(event) => {
                                const airlineCode = event.target.value.toUpperCase();
                                form.setData({
                                    ...form.data,
                                    airline_code: airlineCode,
                                    flight_number:
                                        airlineCode === form.data.airline_code.toUpperCase() ? form.data.flight_number : '',
                                });
                                form.clearErrors('flight_code');
                            }}
                        />
                        <datalist id="airline-code-options">
                            {airlineCodes.map((code) => {
                                const airline = knownAirlines.find((item) => item.code === code);
                                return <option key={code} value={code} label={airline?.name ?? 'Previously used airline code'} />;
                            })}
                        </datalist>
                        <p className="text-muted-foreground text-xs">Choose a suggestion or enter another two-character code.</p>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="flight_number">Airline-assigned flight number</Label>
                        <Input
                            id="flight_number"
                            inputMode="numeric"
                            maxLength={4}
                            value={form.data.flight_number}
                            placeholder="102"
                            onChange={(event) => {
                                form.setData('flight_number', event.target.value);
                                form.clearErrors('flight_code');
                            }}
                        />
                        <div className="grid gap-2">
                            <p className="text-muted-foreground text-xs">
                                {flightNumberOptions.length > 0
                                    ? `Previously used numbers for ${selectedAirlineCode}:`
                                    : `No saved numbers for ${selectedAirlineCode || 'this airline'} yet. Enter a new number above.`}
                            </p>
                            {flightNumberOptions.length > 0 && (
                                <div className="flex flex-wrap gap-2">
                                    {flightNumberOptions.map((number) => (
                                        <Button
                                            key={number}
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => {
                                                form.setData('flight_number', number);
                                                form.clearErrors('flight_code');
                                            }}
                                        >
                                            {number}
                                        </Button>
                                    ))}
                                </div>
                            )}
                            <p className="text-muted-foreground text-xs">You can also type a new airline-assigned number above.</p>
                        </div>
                    </div>

                    <p className="text-muted-foreground text-sm md:col-span-2" role="status">
                        Flight code preview: <span className="font-medium">{previewCode}</span>
                    </p>
                    {form.errors.flight_code && <p className="text-destructive text-sm md:col-span-2">{form.errors.flight_code}</p>}

                    <div className="flex gap-2 md:col-span-2">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Saving…' : editingId ? 'Save changes' : 'Add flight'}
                        </Button>
                        {editingId && (
                            <Button type="button" variant="outline" onClick={resetForm}>
                                Cancel
                            </Button>
                        )}
                    </div>
                </form>

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted/50">
                            <tr>
                                <th className="p-3 font-medium">Flight code</th>
                                <th className="p-3 font-medium">Bags</th>
                                <th className="p-3 font-medium">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {records.map((flight) => (
                                <tr key={flight.id} className="border-t">
                                    <td className="p-3">{flight.flight_code}</td>
                                    <td className="p-3">{flight.baggage_items_count}</td>
                                    <td className="p-3">
                                        <div className="flex gap-2">
                                            <Button type="button" variant="outline" size="sm" onClick={() => edit(flight)}>
                                                Edit
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="destructive"
                                                size="sm"
                                                disabled={deleteForm.processing}
                                                onClick={() => remove(flight)}
                                            >
                                                Delete
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {records.length === 0 && (
                                <tr>
                                    <td colSpan={3} className="text-muted-foreground p-8 text-center">
                                        No flights have been added yet.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}