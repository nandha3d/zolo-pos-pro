import { Head, useForm } from '@inertiajs/react';
import { MerchantShell } from '@/components/patterns/MerchantShell';
import { FormField, FormPage } from '@/components/patterns/PageTemplates';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

interface SupplierRecord {
    id: number;
    name: string;
    contact_person: string;
    phone: string;
    email?: string | null;
    address?: string | null;
    description?: string | null;
}

export default function SupplierForm({ supplier }: { supplier: SupplierRecord | null }) {
    const isEdit = supplier !== null;
    const title = isEdit ? 'Edit supplier' : 'Add supplier';

    const form = useForm({
        name: supplier?.name ?? '',
        contact_person: supplier?.contact_person ?? '',
        phone: supplier?.phone ?? '',
        email: supplier?.email ?? '',
        address: supplier?.address ?? '',
        description: supplier?.description ?? '',
    });

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const raw = new FormData(e.currentTarget);
        form.transform(() => ({
            name: String(raw.get('name') ?? form.data.name),
            contact_person: String(raw.get('contact_person') ?? form.data.contact_person),
            phone: String(raw.get('phone') ?? form.data.phone),
            email: String(raw.get('email') ?? form.data.email),
            address: String(raw.get('address') ?? form.data.address),
            description: String(raw.get('description') ?? form.data.description),
        }));
        if (isEdit && supplier) {
            form.put(`/suppliers/${supplier.id}`);
        } else {
            form.post('/suppliers');
        }
    };

    return (
        <MerchantShell header={title}>
            <Head title={title} />
            <FormPage
                title={title}
                subtitle="Maintain supplier billing and procurement contact metadata"
                backHref="/suppliers"
                backLabel="All suppliers"
                cardTitle={isEdit ? `Editing ${supplier?.name}` : 'New Supplier Profile'}
                submitLabel="Save supplier"
                processing={form.processing}
                onSubmit={handleSubmit}
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField id="name" label="Name" required error={form.errors.name}>
                        <Input
                            id="name"
                            name="name"
                            maxLength={50}
                            required
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                        />
                    </FormField>

                    <FormField id="contact_person" label="Contact person" required error={form.errors.contact_person}>
                        <Input
                            id="contact_person"
                            name="contact_person"
                            maxLength={50}
                            required
                            value={form.data.contact_person}
                            onChange={(e) => form.setData('contact_person', e.target.value)}
                        />
                    </FormField>

                    <FormField id="phone" label="Phone" required error={form.errors.phone}>
                        <Input
                            id="phone"
                            name="phone"
                            type="tel"
                            maxLength={50}
                            required
                            value={form.data.phone}
                            onChange={(e) => form.setData('phone', e.target.value)}
                        />
                    </FormField>

                    <FormField id="email" label="Email" error={form.errors.email}>
                        <Input
                            id="email"
                            name="email"
                            type="email"
                            maxLength={100}
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                        />
                    </FormField>
                </div>

                <FormField id="address" label="Address" error={form.errors.address}>
                    <Input
                        id="address"
                        name="address"
                        maxLength={300}
                        value={form.data.address}
                        onChange={(e) => form.setData('address', e.target.value)}
                    />
                </FormField>

                <FormField id="description" label="Description" error={form.errors.description}>
                    <Textarea
                        id="description"
                        name="description"
                        maxLength={500}
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                    />
                </FormField>
            </FormPage>
        </MerchantShell>
    );
}
