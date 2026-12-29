import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { roleLabel } from '@/lib/roles';

type Props = {
    id?: string;
    name?: string;
    label?: string;
    roles: string[];
    value?: string;
    defaultValue?: string;
    disabled?: boolean;
    onChange?: (role: string) => void;
};

export default function RoleSelect({
    id,
    name,
    label,
    roles,
    value,
    defaultValue,
    disabled,
    onChange,
}: Props) {
    // A role that was removed from config/access.php stays visible until it is changed.
    const options =
        value === undefined || roles.includes(value)
            ? roles
            : [value, ...roles];

    return (
        <Select
            name={name}
            value={value}
            defaultValue={defaultValue}
            disabled={disabled}
            onValueChange={onChange}
        >
            <SelectTrigger id={id} aria-label={label} className="w-36">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {options.map((role) => (
                    <SelectItem key={role} value={role}>
                        {roleLabel(role)}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
