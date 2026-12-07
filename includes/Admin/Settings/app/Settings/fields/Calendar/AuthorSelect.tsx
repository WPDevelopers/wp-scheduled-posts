import apiFetch from "@wordpress/api-fetch";
import { __, sprintf } from "@wordpress/i18n";
import { addQueryArgs } from "@wordpress/url";
import classNames from "classnames";
import React, { useEffect, useRef, useState } from "react";
import ReactSelect, { ActionMeta, components } from "react-select";
import { selectStyles } from "../../helper/styles";
import { Option } from "./types";

const PER_PAGE = 20;
const ALL: Option = { label: __("All Authors", "wp-scheduled-posts"), value: "all" };

const CheckboxOption = (props) => {
  const isAllSelected = props.selectProps.value.some((selected) => selected.value === "all");
  return (
    <div className={classNames("checkbox-select-menu-list-item", { "blur-item": isAllSelected && props.data.value !== "all" })}>
      <components.Option {...props}>
        <span>{props.label}</span>
      </components.Option>
    </div>
  );
};

// Author filter for the Calendar: searched and loaded from the server a page at a time.
const AuthorSelect = ({ onChange }: { onChange: (value: Option[]) => void }) => {
  const [options, setOptions] = useState<Option[]>([]);
  const [value, setValue] = useState<Option[]>([ALL]);
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(true);
  const [loading, setLoading] = useState(false);
  const request = useRef(0);

  const load = async (pageNum: number, term: string) => {
    const id = ++request.current;
    setLoading(true);
    try {
      const data: Option[] = await apiFetch({
        path: addQueryArgs("/wpscp/v1/authors", { page: pageNum, search: term }),
      });
      // A newer search started while this one was loading.
      if (id !== request.current) return;
      setOptions((prev) => (pageNum === 1 ? data : [...prev, ...data]));
      setHasMore(data.length === PER_PAGE);
    } catch (error) {
      console.error("Failed to load authors:", error);
    } finally {
      if (id === request.current) setLoading(false);
    }
  };

  useEffect(() => {
    const timer = setTimeout(() => {
      setPage(1);
      load(1, search);
    }, search ? 300 : 0);
    return () => clearTimeout(timer);
  }, [search]);

  const update = (next: Option[]) => {
    setValue(next);
    onChange(next);
  };

  const handleChange = (newValue: readonly Option[], actionMeta: ActionMeta<Option>) => {
    let next = [...newValue];
    if (actionMeta.action === "select-option") {
      next = actionMeta.option.value === "all" ? [ALL] : next.filter((item) => item.value !== "all");
    } else if (actionMeta.action === "deselect-option" && actionMeta.option.value === "all") {
      next = [];
    }
    // Nothing picked shows everyone, as in the category filter.
    update(next);
  };

  // The box shows who is picked: one name, or how many.
  const picked = value.filter((item) => item.value !== "all");
  const label = picked.length === 1
    ? picked[0].label
    : picked.length > 1
      ? sprintf(__("%d authors", "wp-scheduled-posts"), picked.length)
      : __("Select Author", "wp-scheduled-posts");

  return (
    <ReactSelect
      options={search ? options : [ALL, ...options]}
      value={value}
      onChange={handleChange}
      onInputChange={(input, meta) => {
        if (meta.action === "input-change") setSearch(input);
        if (meta.action === "menu-close") setSearch("");
      }}
      inputValue={search}
      filterOption={null}
      isLoading={loading}
      onMenuScrollToBottom={() => {
        if (hasMore && !loading) {
          load(page + 1, search);
          setPage(page + 1);
        }
      }}
      components={{ Option: CheckboxOption }}
      styles={selectStyles}
      closeMenuOnSelect={false}
      hideSelectedOptions={false}
      controlShouldRenderValue={false}
      className="checkbox-select wpsp-author-select"
      classNamePrefix="checkbox-select"
      placeholder={label}
      noOptionsMessage={() => __("No authors found", "wp-scheduled-posts")}
      isMulti
    />
  );
};

export default AuthorSelect;
