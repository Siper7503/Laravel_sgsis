import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import {
    send as sendEmailCode,
    verify as verifyEmailCode,
} from '@/routes/two-factor/email';
import { store } from '@/routes/two-factor/login';

type Props = {
    canUseEmailOtp: boolean;
};

export default function TwoFactorChallenge({ canUseEmailOtp }: Props) {
    const [showRecoveryInput, setShowRecoveryInput] = useState<boolean>(false);
    const [showEmailOtp, setShowEmailOtp] = useState<boolean>(false);
    const [emailCodeSent, setEmailCodeSent] = useState<boolean>(false);
    const [code, setCode] = useState<string>('');

    const authConfigContent = useMemo<{
        title: string;
        description: string;
        toggleText: string;
    }>(() => {
        if (showRecoveryInput) {
            return {
                title: 'Recovery code',
                description:
                    'Please confirm access to your account by entering one of your emergency recovery codes.',
                toggleText: 'login using an authentication code',
            };
        }

        if (showEmailOtp) {
            return {
                title: 'Email verification code',
                description:
                    'Enter the six-digit code sent to your verified email address.',
                toggleText: 'login using a recovery code',
            };
        }

        return {
            title: 'Authentication code',
            description:
                'Enter the authentication code provided by your authenticator application.',
            toggleText: 'login using a recovery code',
        };
    }, [showEmailOtp, showRecoveryInput]);

    setLayoutProps({
        title: authConfigContent.title,
        description: authConfigContent.description,
    });

    const toggleRecoveryMode = (clearErrors: () => void): void => {
        setShowRecoveryInput(!showRecoveryInput);
        setShowEmailOtp(false);
        clearErrors();
        setCode('');
    };

    return (
        <>
            <Head title="Two-factor authentication" />

            <div className="space-y-6">
                <Form
                    {...(showEmailOtp ? verifyEmailCode.form() : store.form())}
                    className="space-y-4"
                    resetOnError
                    resetOnSuccess={!showRecoveryInput}
                    onError={() => setCode('')}
                >
                    {({ errors, processing, clearErrors }) => (
                        <>
                            {showRecoveryInput ? (
                                <>
                                    <Input
                                        name="recovery_code"
                                        type="text"
                                        placeholder="Enter recovery code"
                                        autoFocus={showRecoveryInput}
                                        required
                                    />
                                    <InputError
                                        message={errors.recovery_code}
                                    />
                                </>
                            ) : (
                                <div className="flex flex-col items-center justify-center space-y-3 text-center">
                                    <div className="flex w-full items-center justify-center">
                                        <InputOTP
                                            name="code"
                                            maxLength={OTP_MAX_LENGTH}
                                            value={code}
                                            onChange={(value) => setCode(value)}
                                            disabled={processing}
                                            pattern={REGEXP_ONLY_DIGITS}
                                            autoFocus
                                        >
                                            <InputOTPGroup>
                                                {Array.from(
                                                    { length: OTP_MAX_LENGTH },
                                                    (_, index) => (
                                                        <InputOTPSlot
                                                            key={index}
                                                            index={index}
                                                        />
                                                    ),
                                                )}
                                            </InputOTPGroup>
                                        </InputOTP>
                                    </div>
                                    <InputError message={errors.code} />
                                </div>
                            )}

                            <Button
                                type="submit"
                                className="w-full"
                                disabled={processing}
                            >
                                Continue
                            </Button>

                            <div className="text-center text-sm text-muted-foreground">
                                <span>or you can </span>
                                <button
                                    type="button"
                                    className="cursor-pointer text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                                    onClick={() =>
                                        toggleRecoveryMode(clearErrors)
                                    }
                                >
                                    {authConfigContent.toggleText}
                                </button>
                            </div>
                        </>
                    )}
                </Form>

                {canUseEmailOtp && (
                    <div className="space-y-3 border-t pt-4">
                        {emailCodeSent && showEmailOtp && (
                            <p className="text-center text-sm text-muted-foreground">
                                A code was sent to your verified email address.
                                It expires in 10 minutes.
                            </p>
                        )}

                        {emailCodeSent && !showEmailOtp ? (
                            <Button
                                type="button"
                                variant="outline"
                                className="w-full"
                                onClick={() => setShowEmailOtp(true)}
                            >
                                Use the code sent by email
                            </Button>
                        ) : (
                            <Form
                                {...sendEmailCode.form()}
                                onSuccess={() => {
                                    setShowRecoveryInput(false);
                                    setShowEmailOtp(true);
                                    setEmailCodeSent(true);
                                    setCode('');
                                }}
                            >
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        className="w-full"
                                        disabled={processing}
                                    >
                                        {emailCodeSent
                                            ? 'Resend code by email'
                                            : 'Send a code by email'}
                                    </Button>
                                )}
                            </Form>
                        )}

                        {showEmailOtp && (
                            <Button
                                type="button"
                                variant="ghost"
                                className="w-full"
                                onClick={() => {
                                    setShowEmailOtp(false);
                                    setCode('');
                                }}
                            >
                                Use authenticator app instead
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}
