import React, { useCallback, useEffect, useMemo } from 'react';
import ReactSelect, { ActionMeta, components } from 'react-select';
import { selectStyles } from '../../helper/styles';
import { Option, SelectWrapperProps } from './types';

export const getOptionsFlatten = (options: Option[]) => {
  const optionsArray = [];
  options.forEach((category) => {
    if (category.options) {
      optionsArray.push(...category.options);
    } else {
      optionsArray.push(category);
    }
  });
  return optionsArray;
};

export const addAllOption = (options: Option[]) => {
  return [{ label: 'All', value: 'all' }, ...Object.values(options || [])];
};

const ReactSelectWrapper: React.FC<SelectWrapperProps> = ({
  options,
  value,
  onChange,
  showTags = false,
  dotClass,
  ...rest
}) => {
  const allOption = useMemo(() => addAllOption(options), [options]);
  const allOptionFlatten = useMemo(
    () => getOptionsFlatten(allOption),
    [allOption]
  );
  // const [selectedPostType, setSelectedPostType] =
  //   useState<MultiValue<Option>>(allOptionFlatten);

  const Option = (props) => {
    return (
      <div className="checkbox-select-menu-list-item">
        <components.Option {...props}>
          {/* every span here is drawn as a checkbox, so the dot is an <i> inside the label */}
          <span>{dotClass && props.data.value !== 'all' && <i className={'wpsp-type-dot ' + dotClass(props.data.value)} aria-hidden="true" />}{props.label}</span>
        </components.Option>
      </div>
    );
  };

  const isTags = useCallback(
    (item) => {
      if (allOptionFlatten.length === value.length) {
        if (allOptionFlatten.length === 2) {
          return item.value !== 'all';
        }
        return item.value === 'all';
      }
      return true;
    },
    [allOptionFlatten, value]
  );

  // Add and remove
  const handleChange = (newValue: Option[], actionMeta: ActionMeta<any>) => {
    if (actionMeta.action === 'select-option') {
      if (actionMeta.option.value === 'all') {
        newValue = allOptionFlatten;
      } else {
        newValue = newValue.filter((item) => item.value !== 'all');
        if (
          newValue.length === Object.values(getOptionsFlatten(options)).length
        ) {
          newValue = allOptionFlatten;
        }
      }
    } else if (actionMeta.action === 'deselect-option') {
      if (actionMeta.option.value === 'all') {
        newValue = [];
      } else {
        newValue = newValue.filter((item) => item.value !== 'all');
        // if (newValue.length === 0) {
        //   newValue = allOptionFlatten;
        // }
      }
    }
    onChange(newValue);
  };
  const removeItem = (item) => {
    const updatedItems = value.filter((i) => i !== item);
    handleChange(updatedItems, {
      action: 'deselect-option',
      option: item,
    });
  };

  useEffect(() => {
    // onChange(selectedPostType);
  }, []);

  useEffect(() => {
    // setSelectedPostType(allOptionFlatten);
    // console.log(options);
  }, [options]);

  return (
    <>
      <ReactSelect
        {...rest}
        options={allOption}
        value={value}
        onChange={handleChange}
        components={{
          Option,
        }}
        styles={selectStyles}
        closeMenuOnSelect={false}
        hideSelectedOptions={false}
        autoFocus={false}
        controlShouldRenderValue={false}
        className="checkbox-select"
        classNamePrefix="checkbox-select"
        isMulti
      />
      {showTags && (
        <div className="selected-options">
          <ul>
            {value
              ?.filter((item) => isTags(item))
              .map((item, index) => (
                <li key={index}>
                  {' '}
                  {item?.label}{' '}
                  <button onClick={ () => !rest.isDisabled && removeItem(item) }>
                    {' '}
                    <i className="wpsp-icon wpsp-close"></i>{' '}
                  </button>{' '}
                </li>
              ))}
          </ul>
        </div>
      )}
    </>
  );
};

export default ReactSelectWrapper;
