import { Link } from '@inertiajs/react';

export default function TautanAksi({ href, children, ...props }) {
    return (
        <Link href={href} {...props} className="text-xs font-semibold text-brand-600 hover:underline">
            {children} →
        </Link>
    );
}
