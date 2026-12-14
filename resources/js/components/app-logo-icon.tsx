import type { ImgHTMLAttributes } from 'react';

type Props = Omit<ImgHTMLAttributes<HTMLImageElement>, 'src'>;

export default function AppLogoIcon({
    alt = 'Logo SGSIS-CO',
    ...props
}: Props) {
    return <img src="/images/sgsis-logo.png" alt={alt} {...props} />;
}
