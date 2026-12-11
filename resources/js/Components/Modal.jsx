import {
    Dialog,
    DialogPanel,
    Transition,
    TransitionChild,
} from '@headlessui/react';
import { useEffect } from 'react';

export default function Modal({
    children,
    show = false,
    maxWidth = '2xl',
    closeable = true,
    onClose = () => {},
}) {
    useEffect(() => {
        if (typeof window === 'undefined' || !window.__lenis) return undefined;
        if (show) {
            window.__lenis.stop();
        } else {
            window.__lenis.start();
        }
        return () => {
            window.__lenis?.start();
        };
    }, [show]);

    const close = () => {
        if (closeable) {
            onClose();
        }
    };

    const maxWidthClass = {
        sm: 'sm:max-w-sm',
        md: 'sm:max-w-md',
        lg: 'sm:max-w-lg',
        xl: 'sm:max-w-xl',
        '2xl': 'sm:max-w-2xl',
        '3xl': 'sm:max-w-3xl',
        '4xl': 'sm:max-w-4xl',
        '5xl': 'sm:max-w-5xl',
    }[maxWidth] || 'sm:max-w-2xl';

    return (
        <Transition show={show} leave="duration-150">
            <Dialog
                as="div"
                id="modal"
                className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto px-4 py-6 transition-all sm:px-6"
                data-lenis-prevent
                onClose={close}
            >
                <TransitionChild
                    enter="ease-out duration-150"
                    enterFrom="opacity-0"
                    enterTo="opacity-100"
                    leave="ease-in duration-100"
                    leaveFrom="opacity-100"
                    leaveTo="opacity-0"
                >
                    <div className="fixed inset-0 bg-ink-900/60" />
                </TransitionChild>

                <TransitionChild
                    enter="ease-out duration-150"
                    enterFrom="opacity-0 translate-y-2 sm:scale-95"
                    enterTo="opacity-100 translate-y-0 sm:scale-100"
                    leave="ease-in duration-100"
                    leaveFrom="opacity-100 translate-y-0 sm:scale-100"
                    leaveTo="opacity-0 translate-y-2 sm:scale-95"
                >
                    <DialogPanel
                        className={`relative z-10 my-auto w-full max-h-[90vh] transform overflow-y-auto rounded-lg bg-white shadow-xl transition-all ${maxWidthClass}`}
                    >
                        {children}
                    </DialogPanel>
                </TransitionChild>
            </Dialog>
        </Transition>
    );
}
